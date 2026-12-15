# Engine

The sources and the build of the `foehn-bergamot` binary that the Composer plugin downloads. This folder is not in the package that Composer installs (`.gitattributes` has `export-ignore`).

| File            | What it is                                                                                       |
| --------------- | ------------------------------------------------------------------------------------------------ |
| `foehn_cli.cpp` | Our command-line program. It reads records on stdin and writes the translations on stdout.       |
| `ENGINE_REF`    | The repository and the commit of the engine source (`mozilla/translations`, folder `inference`). |
| `build.sh`      | Builds a fully static binary in an Alpine container, for the architecture of the machine.        |
| `smoke-test.sh` | Translates a sentence with a binary and the `en-fr` model of `../engine.lock.json`.              |

## The program

Each record on stdin is a kind byte (`T` for text, `H` for HTML), the text and a NUL byte. The program translates all records in one batch and writes each translation followed by a NUL byte, in the same order. The only argument that it needs is `--model-config-paths <config.yml>`.

## Build

```bash
docker run --rm -v "$PWD:/src" -v "$PWD/dist:/out" alpine:3.21 sh /src/packages/bergamot/engine/build.sh /out
packages/bergamot/engine/smoke-test.sh dist/foehn-bergamot-linux-x86_64 packages/bergamot/engine.lock.json
```

The build takes about 6 minutes. The script builds for the architecture of the machine: run it on x86_64 for `linux-x86_64` and on arm64 for `linux-arm64`. The binary is fully static (musl), so it runs on Alpine, Debian and Ubuntu. The arm64 build turns off the WebAssembly-compatible sources and ONNX SGEMM, and sets the ARM flags.

## Update the engine

1. Change `ENGINE_COMMIT` in `ENGINE_REF`, and the commit in `../NOTICE`.
2. Open a pull request. The `bergamot-engine` workflow builds and tests both binaries.
3. After the merge, run the workflow by hand with the next release number. It publishes the release `bergamot-engine-<n>` and opens a pull request that pins the tag and the SHA-256 of each binary in `../engine.lock.json`.

## Update the models

The models come from Mozilla Remote Settings: `https://firefox.settings.services.mozilla.com/v1/buckets/main/collections/translations-models/records`. A file is at `https://firefox-settings-attachments.cdn.mozilla.net/<attachment.location>`. Take the latest version of each pair, with its three files (`model`, `lex` and `vocab`, or `srcvocab` and `trgvocab`), and write each `id`, `attachment.location`, `attachment.hash` (SHA-256) and `attachment.size` in `../engine.lock.json`.

## Licence

The engine is under the Mozilla Public License 2.0. The release carries `LICENSE-MPL` and `NOTICE`, with the link to the exact source.
