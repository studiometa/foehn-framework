import { describe, expect, it } from "vitest";
import { addCssEntryAssets, type ManifestChunk } from "../../src/utils/manifest.js";

/**
 * The manifest of Vite 6 and 7 for a CSS entry that references two fonts: the
 * entry has no `assets` array.
 */
function manifest(): Record<string, ManifestChunk> {
    return {
        "src/css/app.css": {
            file: "assets/app-CG6mzSKt.css",
            src: "src/css/app.css",
            isEntry: true,
        },
        "src/fonts/a-regular.woff2": {
            file: "assets/a-regular-3koYudZ5.woff2",
            src: "src/fonts/a-regular.woff2",
        },
    };
}

const bundle = {
    "assets/app-CG6mzSKt.css": {
        type: "asset",
        fileName: "assets/app-CG6mzSKt.css",
        source: '@font-face{src:url(./a-regular-3koYudZ5.woff2) format("woff2"),url("./a-bold-ZQmWo199.woff2?v=1#x")}body{background:url(https://example.com/bg.png)}',
    },
    "assets/a-regular-3koYudZ5.woff2": {
        type: "asset",
        fileName: "assets/a-regular-3koYudZ5.woff2",
    },
    "assets/a-bold-ZQmWo199.woff2": {
        type: "asset",
        fileName: "assets/a-bold-ZQmWo199.woff2",
    },
    "assets/app-CLAK2ypa.js": {
        type: "chunk",
        fileName: "assets/app-CLAK2ypa.js",
    },
};

describe("addCssEntryAssets", () => {
    it("lists the files a CSS entry references, by their file in the build", () => {
        const result = manifest();

        expect(addCssEntryAssets(result, bundle)).toBe(true);
        expect(result["src/css/app.css"].assets).toEqual([
            "assets/a-regular-3koYudZ5.woff2",
            "assets/a-bold-ZQmWo199.woff2",
        ]);
    });

    it("ignores a URL that is not a file of the build", () => {
        const result = manifest();

        addCssEntryAssets(result, bundle);

        expect(result["src/css/app.css"].assets).not.toContain("https://example.com/bg.png");
    });

    it("keeps the assets Vite 8 already wrote", () => {
        const result = manifest();
        result["src/css/app.css"].assets = ["assets/a-regular-3koYudZ5.woff2"];

        expect(addCssEntryAssets(result, bundle)).toBe(false);
        expect(result["src/css/app.css"].assets).toEqual(["assets/a-regular-3koYudZ5.woff2"]);
    });

    it("reads a stylesheet whose source is bytes", () => {
        const result = manifest();
        const source = new TextEncoder().encode("a{src:url(a-regular-3koYudZ5.woff2)}");

        addCssEntryAssets(result, {
            ...bundle,
            "assets/app-CG6mzSKt.css": { ...bundle["assets/app-CG6mzSKt.css"], source },
        });

        expect(result["src/css/app.css"].assets).toEqual(["assets/a-regular-3koYudZ5.woff2"]);
    });

    it("does not change an entry that references no file", () => {
        const result = manifest();

        expect(
            addCssEntryAssets(result, {
                "assets/app-CG6mzSKt.css": {
                    type: "asset",
                    fileName: "assets/app-CG6mzSKt.css",
                    source: "body{color:red}",
                },
            }),
        ).toBe(false);
        expect(result["src/css/app.css"]).not.toHaveProperty("assets");
    });
});
