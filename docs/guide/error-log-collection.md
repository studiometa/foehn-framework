# Collect the Error Log

Føhn writes the errors of the site to a file: one JSON line per error, with the OpenTelemetry field names. Føhn does not send the file anywhere. A log collector of the infrastructure reads the file and sends the entries to your log store. This page gives a recipe for three collectors: Grafana Alloy, Vector and Fluent Bit.

To send errors from PHP instead, use a [reporter](/guide/error-reporting) or the [PSR-3 logger](/guide/error-reporting#logger).

## Before you start

1. Turn recording on. In `local` and `development`, it is on. In the other environments, set the `FOEHN_RECORD_ERRORS=1` environment variable for PHP-FPM and for WP-CLI, or set `recordErrors: true` in a config file. See [ErrorsConfig](/api/errors-config).
2. Find the file. It is `var/log/foehn/errors.jsonl` in the project, or `errors.jsonl` in the directory that `FOEHN_ERROR_LOG_DIR` gives. In the [runtime image](/guide/docker-image), it is `/var/log/foehn/errors.jsonl`. The examples below use `/srv/acme/var/log/foehn/errors.jsonl`.
3. Give the collector the permission to read the file.

Read `errors.jsonl` only, not `errors.*.jsonl`. When the file reaches 256 KB, Føhn renames it to `errors.1.jsonl` and starts a new `errors.jsonl`. The three collectors follow a file by its inode, so they read the end of the renamed file and then the new file.

## One entry

```json
{
  "time": "2026-12-09T10:42:13Z",
  "level": "warning",
  "handled": false,
  "source": null,
  "exception.type": "E_WARNING",
  "exception.message": "Undefined variable $price",
  "exception.stacktrace": "theme/app/Controllers/ProductController.php:24 App\\Controllers\\ProductController->handle()\n+14 other frames",
  "fingerprint": "3fa2c1b4",
  "file": "theme/app/Controllers/ProductController.php",
  "line": 24,
  "twig": null,
  "previous": [],
  "method": "GET",
  "url": "/products/lamp/?color",
  "template": "single-product",
  "controller": "App\\Controllers\\ProductController",
  "view": "pages/product.twig",
  "context": ["post", "site"],
  "http.request.id": null,
  "service.name": "acme/site",
  "service.version": "1.4.0",
  "deployment.environment.name": "production",
  "foehn.version": "0.14.0"
}
```

See [The fields of an entry](/guide/troubleshooting#the-fields-of-an-entry). Use `service.name`, `deployment.environment.name` and `level` as labels: they have few values. Do not use `fingerprint`, `url` or `http.request.id` as labels: they have many values.

## Grafana Alloy

Alloy reads the file, parses the JSON, and sends the entries to Loki:

```alloy
local.file_match "foehn_errors" {
  path_targets = [{"__path__" = "/srv/acme/var/log/foehn/errors.jsonl"}]
}

loki.source.file "foehn_errors" {
  targets    = local.file_match.foehn_errors.targets
  forward_to = [loki.process.foehn_errors.receiver]
}

loki.process "foehn_errors" {
  stage.json {
    expressions = {
      time         = "time",
      level        = "level",
      service_name = "\"service.name\"",
      environment  = "\"deployment.environment.name\"",
    }
  }

  stage.timestamp {
    source = "time"
    format = "RFC3339"
  }

  stage.labels {
    values = {
      level        = "",
      service_name = "",
      environment  = "",
    }
  }

  forward_to = [loki.write.default.receiver]
}

loki.write "default" {
  endpoint {
    url = "https://loki.example.com/loki/api/v1/push"
  }
}
```

The names with a dot are in double quotes: in a JSON expression, a dot reads a nested field.

## Vector

Vector reads the file, puts the JSON fields at the top of the event, and sends it to Loki:

```toml
[sources.foehn_errors]
type = "file"
include = ["/srv/acme/var/log/foehn/errors.jsonl"]

[transforms.foehn_errors_json]
type = "remap"
inputs = ["foehn_errors"]
source = '''
. = parse_json!(string!(.message))
.timestamp = parse_timestamp!(string!(.time), format: "%+")
.service_name = ."service.name"
.environment = ."deployment.environment.name"
'''

[sinks.loki]
type = "loki"
inputs = ["foehn_errors_json"]
endpoint = "https://loki.example.com"
encoding.codec = "json"
labels.level = "{{ level }}"
labels.service_name = "{{ service_name }}"
labels.environment = "{{ environment }}"
```

Replace the `loki` sink with the sink of your log store, such as `opentelemetry`, `elasticsearch` or `http`.

## Fluent Bit

Fluent Bit needs a parser that reads the time of the entry. Add it to the parsers file:

```ini
[PARSER]
    Name        foehn_errors
    Format      json
    Time_Key    time
    Time_Format %Y-%m-%dT%H:%M:%SZ
    Time_Keep   On
```

Then read the file and send it to Loki:

```ini
[SERVICE]
    Parsers_File parsers.conf

[INPUT]
    Name    tail
    Path    /srv/acme/var/log/foehn/errors.jsonl
    Tag     foehn.errors
    Parser  foehn_errors
    DB      /var/lib/fluent-bit/foehn-errors.db

[OUTPUT]
    Name    loki
    Match   foehn.errors
    Host    loki.example.com
    Port    443
    tls     On
    labels  job=foehn, level=$level
```

The `DB` file keeps the position in the file, so a restart does not send the entries again.

## Related

- [Problems and Errors](/guide/troubleshooting#the-error-log)
- [ErrorsConfig](/api/errors-config)
- [Error Reporting](/guide/error-reporting)
- [Request Trace](/guide/request-trace#signed-requests)
