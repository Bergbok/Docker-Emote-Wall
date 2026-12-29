import { DurableObject } from "cloudflare:workers";

const PORT = 80;
const INACTIVITY_TIMEOUT_MS = 10 * 60 * 1000;

/** runs the container, which stops when it's been idle for a while */
export class EmoteWall extends DurableObject<Env> {
	private readonly container: Container;
	private starting: Promise<void> | undefined;
	private ready = false;

	constructor(ctx: DurableObjectState, env: Env) {
		super(ctx, env);
		if (!ctx.container) throw new Error("No container is configured for this Durable Object");
		this.container = ctx.container;
		if (this.container.running) {
			void ctx.blockConcurrencyWhile(async () => {
				// replace containers from before a deploy or a changed secret
				const info = await this.container.inspect();
				if (info && info.labels.version !== env.VERSION.id) {
					await this.container.destroy();
				} else {
					await this.container.setInactivityTimeout(INACTIVITY_TIMEOUT_MS);
				}
			});
		}
	}

	override async fetch(request: Request): Promise<Response> {
		if (!this.ready || !this.container.running) {
			// concurrent requests share one startup
			this.starting ??= this.start(new URL(request.url).origin).finally(() => {
				this.starting = undefined;
			});
			await this.starting;
		}

		const url = new URL(request.url);
		url.protocol = "http:";
		url.host = "container";
		return this.container.getTcpPort(PORT).fetch(new Request(url, request));
	}

	private async start(origin: string): Promise<void> {
		this.ready = false;
		if (!this.container.running) {
			this.container.start({
				image: this.container.images.base!,
				instance: "lite",
				enableInternet: true,
				env: {
					PUBLIC_URL: origin,
					ALLOWED_ORIGINS: this.env.ALLOWED_ORIGINS ?? "",
					TWITCH_CLIENT_ID: this.env.TWITCH_CLIENT_ID ?? "",
					TWITCH_CLIENT_SECRET: this.env.TWITCH_CLIENT_SECRET ?? "",
				},
				labels: { version: this.env.VERSION.id },
			});
			this.ctx.waitUntil(
				this.container.monitor().catch((error: unknown) => {
					console.error("Container failed:", error);
				}),
			);
			await this.container.setInactivityTimeout(INACTIVITY_TIMEOUT_MS);
		}

		const port = this.container.getTcpPort(PORT);
		const deadline = Date.now() + 30_000;
		while (Date.now() < deadline && this.container.running) {
			try {
				const response = await port.fetch("http://container/feedback", {
					signal: AbortSignal.timeout(2000),
				});
				await response.body?.cancel();
				if (response.ok) {
					this.ready = true;
					return;
				}
			} catch {
				// not listening yet
			}
			await scheduler.wait(200);
		}
		throw new Error("Container did not become ready");
	}
}

export default {
	async fetch(request, env): Promise<Response> {
		if (!env.TWITCH_CLIENT_ID || !env.TWITCH_CLIENT_SECRET) {
			return new Response("TWITCH_CLIENT_ID and TWITCH_CLIENT_SECRET aren't set", { status: 500 });
		}
		// the wall and its login only work on the address the container was started
		// with, so each address (workers.dev, custom domain) gets its own
		const { origin } = new URL(request.url);
		try {
			return await env.EMOTE_WALL.getByName(origin).fetch(request);
		} catch (error) {
			console.error(error);
			return new Response("The Emote Wall is starting up, try again in a moment", {
				status: 503,
				headers: { "Retry-After": "5", "Access-Control-Allow-Origin": "*" },
			});
		}
	},
} satisfies ExportedHandler<Env>;
