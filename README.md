Self-hosted version of [RealityRipple's Home-Made Emote Wall](https://github.com/RealityRipple/EmoteWall) for Twitch, including its [authentication server](https://github.com/RealityRipple/emote-wall-auth), so that it keeps working without realityripple.com. Runs on Docker or [Cloudflare Containers](https://developers.cloudflare.com/containers/).

One container serves the Emote Wall itself at `/`, already set up to use your server and client ID, along with Twitch logins, token refreshing and the Twitch API proxy.

### Setup

Get the code, and create a [Twitch application](https://dev.twitch.tv/console/apps) with the client type "Confidential":

```bash
git clone --recursive https://github.com/Bergbok/Docker-Emote-Wall-Auth.git
cd Docker-Emote-Wall-Auth
cp .env.example .env
nano .env
```

The application's OAuth Redirect URL has to be exactly `<address of your server>/t/login`: no `.php`, no trailing slash. Twitch requires `https://`, except for `http://localhost`.

#### Docker

Set `PUBLIC_URL` in `.env` to the address of your server. That's `http://localhost:4200` if you only use it on the same PC, or otherwise a domain with a reverse proxy that handles HTTPS.

```bash
docker compose up -d --build
```

Or without cloning:

```bash
docker run -d -p 4200:80 --name emote-wall --restart unless-stopped \
	-e PUBLIC_URL=http://localhost:4200 \
	-e TWITCH_CLIENT_ID=... \
	-e TWITCH_CLIENT_SECRET=... \
	ghcr.io/bergbok/emote-wall # or bergb0k/emote-wall
```

#### Cloudflare

Needs the [Workers Paid plan](https://developers.cloudflare.com/containers/platform/pricing/), [pnpm](https://pnpm.io) 12, and Docker running locally to build the image.

First edit [wrangler.toml](./wrangler.toml): set `account_id` to your own account, and `routes` to your own domain. Remove `routes` to only use a `workers.dev` address.

```bash
pnpm install
pnpm wrangler login
pnpm run secrets # asks for the client ID and secret
pnpm run deploy
```

The address is printed at the end; `PUBLIC_URL` isn't used. The container can take a few minutes to become available after the first deploy. It stops after 10 minutes without requests, and starts again on the next one.

### Usage

Open the address in OBS as a browser source, and log in using Interact.

To change the wall's settings, save a wall as `EmoteWall.html` in this directory and rebuild (or, with Docker, mount it at `/wall/EmoteWall.html` and restart). Either edit a copy of [emotes.html](https://github.com/RealityRipple/EmoteWall/blob/master/emotes.html) according to [CONFIG.md](https://github.com/RealityRipple/EmoteWall/blob/master/CONFIG.md), or use the [official wizard](https://realityripple.com/Tools/Twitch/EmoteWall). The server address and client ID are filled in automatically.

> [!WARNING]
> Anyone who can reach your server can read this file. Don't put tokens (`oauth_refresh`, `token`) in it if the server is public; log in using the button instead.

Walls hosted elsewhere work too: save the page served at `/`, and add its origin to `ALLOWED_ORIGINS` in `.env` or `wrangler.toml`. Local files and `localhost` are always allowed. Setting it to `*` allows every site, which lets any link steal the tokens of someone who logs in through it.

### Development

[src/auth](./src/auth) and [src/client](./src/client) are unmodified submodules of the upstream projects. Fixes to the auth server are in [src/patches](./src/patches); if one no longer applies after a submodule update, the build fails.

```bash
pnpm dev       # run the Worker and container at http://localhost:4200
pnpm typegen   # generate the types that check needs
pnpm run check # format, lint and type check the Worker (Vite+)
```

If the container never starts in `pnpm dev` on Linux:
- Tailscale and some VPNs enable a setting that [breaks local Cloudflare containers](https://github.com/cloudflare/workerd/issues/6860). To turn it off until the next reboot: `sudo sysctl -w net.ipv4.conf.all.src_valid_mark=0`
- A firewall may block connections from containers to the host. For ufw: `sudo ufw allow in on docker0`

The Cloudflare Vite plugin is kept at v1, as v2 doesn't support `wrangler.toml`.
