# studiometa/foehn-bergamot

Local translation engine for [Føhn](https://github.com/studiometa/foehn-framework). A Composer plugin downloads [Bergamot](https://github.com/mozilla/translations) (the engine of Firefox Translations) as a static binary, with its models, into `vendor/`. A PHP class runs it. No text leaves the server.

See the [documentation](https://studiometa.github.io/foehn-framework/guide/bergamot).

The binary is built from MPL-2.0 sources. See [`NOTICE`](NOTICE) and [`LICENSE-MPL`](LICENSE-MPL). The build files are in [`engine/`](engine).
