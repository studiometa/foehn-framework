### Fixed

- With uploads in a bucket, `GlideTransformer` writes each image transform with the ACL of the uploads (`public-read`, or `S3_UPLOADS_OBJECT_ACL`), and no longer `private`. nginx can then serve `/_image/` from the bucket without PHP. The results written private before stay private: delete `cache/glide/` in the bucket, or set their ACL (see the Images guide)
- The Images guide shows the nginx rule that serves `/_image/` from a bucket and falls back to PHP
