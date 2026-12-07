import { existsSync, mkdtempSync, mkdirSync, readFileSync, rmSync, writeFileSync } from "node:fs";
import { tmpdir } from "node:os";
import { dirname, join, resolve } from "node:path";
import { afterEach, beforeEach, describe, expect, it } from "vitest";
import { build } from "vite";
import { foehn } from "../src/plugin.js";

/**
 * A real build of a theme entry with a dynamic import.
 *
 * Vite writes the dependencies of a dynamic import into the bundle, and preloads them
 * with `<link rel="modulepreload">` from the URL it builds with `base`. The theme is
 * served from `/wp-content/themes/<theme>/dist/`, not from the site root.
 */
/**
 * The built code of the `src/app.js` entry, found through the manifest.
 */
function entryCode(themeDir: string): string {
    const manifest = JSON.parse(readFileSync(join(themeDir, "dist/.vite/manifest.json"), "utf8"));

    return readFileSync(join(themeDir, "dist", manifest["src/app.js"].file), "utf8");
}

describe("foehn build", () => {
    let themeDir: string;

    beforeEach(() => {
        themeDir = mkdtempSync(join(tmpdir(), "foehn-vite-build-"));
        mkdirSync(join(themeDir, "src"));
        writeFileSync(join(themeDir, "src/app.js"), 'import("./lazy.js").then((m) => m.run());\n');
        writeFileSync(
            join(themeDir, "src/lazy.js"),
            'import "./shared.js";\nexport const run = () => 1;\n',
        );
        writeFileSync(join(themeDir, "src/shared.js"), "export const shared = 1;\n");
    });

    afterEach(() => {
        rmSync(themeDir, { recursive: true, force: true });
    });

    it("preloads the chunks of a dynamic import relative to the bundle, not from the site root", async () => {
        await build({
            root: themeDir,
            configFile: false,
            logLevel: "silent",
            plugins: [foehn({ input: "src/app.js", themeDir })],
        });

        // With `base: '/'`, the preload helper returns `/` + `assets/lazy-….js`, a URL
        // on the site root that answers 404.
        expect(entryCode(themeDir)).not.toMatch(/return["'`]\/["'`]\+/);
    });

    it("writes a source map beside each built script, and no comment that points at it", async () => {
        await build({
            root: themeDir,
            configFile: false,
            logLevel: "silent",
            plugins: [foehn({ input: "src/app.js", themeDir })],
        });

        const manifest = JSON.parse(
            readFileSync(join(themeDir, "dist/.vite/manifest.json"), "utf8"),
        );
        const file = join(themeDir, "dist", manifest["src/app.js"].file);
        const map = JSON.parse(readFileSync(`${file}.map`, "utf8"));

        // Relative to the map, as `wp foehn errors --browser` resolves them
        expect(map.sources.map((source: string) => resolve(dirname(file), source))).toContain(
            join(themeDir, "src/app.js"),
        );
        expect(entryCode(themeDir)).not.toContain("sourceMappingURL");
    });

    it("keeps the base of a project that sets one", async () => {
        await build({
            root: themeDir,
            configFile: false,
            logLevel: "silent",
            base: "/static/",
            plugins: [foehn({ input: "src/app.js", themeDir })],
        });

        expect(entryCode(themeDir)).toMatch(/return["'`]\/static\/["'`]\+/);
    });
    it("does not copy the public directory of the project into the build", async () => {
        // `studiometa/foehn-installer` copies `public/` to the document root. Vite
        // takes the same directory as its own public directory, and would copy its
        // files into the theme build.
        const projectDir = mkdtempSync(join(tmpdir(), "foehn-vite-project-"));
        const theme = join(projectDir, "theme");

        mkdirSync(join(projectDir, "public"));
        writeFileSync(join(projectDir, "public/robots.txt"), "User-agent: *\n");
        mkdirSync(join(theme, "src"), { recursive: true });
        writeFileSync(join(theme, "src/app.js"), "export const app = 1;\n");

        try {
            await build({
                root: projectDir,
                configFile: false,
                logLevel: "silent",
                plugins: [foehn({ input: "src/app.js", themeDir: theme })],
            });

            expect(existsSync(join(theme, "dist/.vite/manifest.json"))).toBe(true);
            expect(existsSync(join(theme, "dist/robots.txt"))).toBe(false);
        } finally {
            rmSync(projectDir, { recursive: true, force: true });
        }
    });

    it("lists the fonts of a CSS entry in the manifest", async () => {
        // Over 4 KB, or Vite inlines it in the stylesheet as a data URL
        mkdirSync(join(themeDir, "src/fonts"));
        writeFileSync(join(themeDir, "src/fonts/body.woff2"), Buffer.alloc(8192, 1));
        writeFileSync(
            join(themeDir, "src/app.css"),
            '@font-face { font-family: Body; src: url("./fonts/body.woff2") format("woff2"); }\n',
        );

        await build({
            root: themeDir,
            configFile: false,
            logLevel: "silent",
            plugins: [foehn({ input: "src/app.css", themeDir })],
        });

        const manifest = JSON.parse(
            readFileSync(join(themeDir, "dist/.vite/manifest.json"), "utf8"),
        );

        expect(manifest["src/app.css"].assets).toEqual([manifest["src/fonts/body.woff2"].file]);
    });

    it("keeps the public directory of a project that sets one", async () => {
        mkdirSync(join(themeDir, "static"));
        writeFileSync(join(themeDir, "static/font.txt"), "font\n");

        await build({
            root: themeDir,
            configFile: false,
            logLevel: "silent",
            publicDir: "static",
            plugins: [foehn({ input: "src/app.js", themeDir })],
        });

        expect(existsSync(join(themeDir, "dist/font.txt"))).toBe(true);
    });
});
