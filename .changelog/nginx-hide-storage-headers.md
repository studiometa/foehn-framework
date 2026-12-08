### Security

- The media proxy and the image transforms of the runtime image no longer send to the browser the headers of OVH Object Storage and RustFS: `x-amz-replication-status`, `x-amz-meta-mtime`, `x-amz-meta-server-side-encryption`, `x-request-id` and `x-rustfs-effective-ec-block-size`. A project with its own nginx rules for the bucket can add the same `proxy_hide_header` lines (see the images guide)
