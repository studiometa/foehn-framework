import { posix } from "node:path";

/**
 * A chunk of the Vite manifest, with the keys this module reads.
 */
export interface ManifestChunk {
    file: string;
    isEntry?: boolean;
    assets?: string[];
    [key: string]: unknown;
}

/**
 * A file of the bundle, with the keys this module reads.
 */
export interface BundleFile {
    type: string;
    fileName: string;
    source?: string | Uint8Array;
}

/** A `url()` in a stylesheet, with or without quotes. */
const CSS_URL = /url\(\s*(['"]?)([^'")]+)\1\s*\)/g;

/**
 * Add to each CSS entry of the manifest the files its stylesheet references, such as
 * fonts, in an `assets` array.
 *
 * Vite 8 writes this array for a CSS entry. Vite 6 and 7 write it only for a
 * JavaScript entry, so `ViteManifest::preloadFonts()` could not find the fonts of a
 * CSS entry. A CSS entry that already has the array is not changed.
 *
 * @returns Whether the manifest changed.
 */
export function addCssEntryAssets(
    manifest: Record<string, ManifestChunk>,
    bundle: Record<string, BundleFile>,
): boolean {
    // Vite adds a hash to each file name, so the base name of a file is unique.
    const assets = new Map<string, string>();
    for (const file of Object.values(bundle)) {
        if (file.type === "asset") {
            assets.set(posix.basename(file.fileName), file.fileName);
        }
    }

    let changed = false;

    for (const chunk of Object.values(manifest)) {
        if (chunk.isEntry !== true || !chunk.file.endsWith(".css") || chunk.assets) {
            continue;
        }

        const stylesheet = bundle[chunk.file];
        if (stylesheet?.type !== "asset" || stylesheet.source === undefined) {
            continue;
        }

        const css =
            typeof stylesheet.source === "string"
                ? stylesheet.source
                : new TextDecoder().decode(stylesheet.source);

        const referenced = [...css.matchAll(CSS_URL)]
            .map(([, , url]) => assets.get(posix.basename(url.split(/[?#]/)[0])))
            .filter((file): file is string => file !== undefined);

        if (referenced.length > 0) {
            chunk.assets = [...new Set(referenced)];
            changed = true;
        }
    }

    return changed;
}
