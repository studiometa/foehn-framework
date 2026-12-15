### Fixed

- The page cache keys a percent-encoded value decoded, so `?foehn_sections=list%2Ccount` and `?genre=rock%2Cjazz` use the file of `?foehn_sections=list,count` and `?genre=rock,jazz` instead of bypassing the cache. The `Fetch` component of `@studiometa/ui` sends this encoded form for its `params`. The drop-in serves the encoded form, and nginx serves the comma form only. A `+`, a double encoding, an encoded name and a member of `name[]` that decodes to a comma are still a bypass
