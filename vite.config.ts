import { cloudflare } from "@cloudflare/vite-plugin";
import { defineConfig } from "vite-plus";

const ignorePatterns = [
	"src/auth/**",
	"src/client/**",
	"src/patches/**",
	"src/worker/wrangler.d.ts",
	"dist/**",
	".vscode/**",
	"**/*.md",
	"**/*.yml",
];

export default defineConfig({
	plugins: [cloudflare()],
	// the same port as Docker, so the redirect URL is the same too
	server: { port: 4200, strictPort: true },
	preview: { port: 4200, strictPort: true },
	// public/ is served by the container
	publicDir: false,
	fmt: { useTabs: true, ignorePatterns },
	lint: { ignorePatterns, options: { typeAware: true, typeCheck: true } },
});
