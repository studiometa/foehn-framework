### Security

- The runtime image sends `X-Content-Type-Options: nosniff` with the media of `/wp-content/uploads/`, its 404, and the image transforms of `/_image/`, so a browser does not read a file with a wrong `Content-Type` as HTML or as a script. The two locations set `add_header_inherit merge`, so the headers of `config/nginx/` still apply.
- `GlideRoute` sends `X-Content-Type-Options: nosniff` with a transform that PHP builds, and with its 400 and 404.
- A project with its own nginx rules for `/wp-content/uploads/` or `/_image/` should add `add_header X-Content-Type-Options nosniff always;` to each location, and to its named 404 location. A location with its own `add_header` loses the `add_header` lines of the `server` level: repeat them there, or add `add_header_inherit merge;` (nginx 1.29.3 or later).
