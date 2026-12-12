# Bunyan access-log privacy

The Docker web server uses `safe-logging.conf` at HTTP scope and explicitly selects
`bunyan_safe` in `default.conf`. The JSON log retains time, a server-generated
request ID, connected client address, standard method, fixed route category,
status, response bytes, request time, and upstream response time.

No original path, query string, referrer, user agent, Host, body, Cookie,
Authorization, Location, or forwarded header is logged. Even unknown methods
and unknown/encoded/future paths produce constant fallback labels. This avoids
depending on a growing denylist of token names and URL encodings. Original
`$request_uri` is only an input to a constant-valued map; it is never a log field.
Using it instead of `$uri` keeps route categories correct after Laravel's internal
redirect to `/index.php`.

## Routes audited

- `/applications/verify/{token}`: single-use registration verification.
- `/attend/{token}`: attendance/meeting access bearer token.
- `/verify/{verificationCode}`: certificate lookup code; conservatively omitted.
- `/reviews`: review tokens arrive in POST bodies; URL queries are omitted too.
- `/api/internal/automation/*`: HMAC/authentication headers and request bodies
  are not logged. Telegram onboarding/relink tokens are body or external bot-link
  values, not additional public Laravel path routes.
- `/admin/login` and every other endpoint: all query keys and values are omitted,
  including passwords, signatures, invitation codes, and future token parameters.

The application routes, token consumption rules, query forwarding, and FastCGI
parameters are unchanged. Only access-log output is transformed.

## Separate Ubuntu host reverse proxy — required equivalent configuration

Building or replacing the Docker web image DOES NOT change host Nginx. The host
must apply the same policy independently, including HTTP-to-HTTPS redirect
servers, HTTPS proxy servers, and default/catch-all servers that can receive
Bunyan traffic. No production installation or reload was performed here.

During an approved deployment, from the reviewed release checkout:

```sh
sudo install -m 0644 docker/nginx/safe-logging.conf /etc/nginx/conf.d/00-bunyan-safe-logging.conf
```

Verify `/etc/nginx/nginx.conf` loads `/etc/nginx/conf.d/*.conf` INSIDE its `http {}`
block. If it does not, add this include inside `http {}` before the server/site
includes, exactly once:

```nginx
include /etc/nginx/conf.d/00-bunyan-safe-logging.conf;
```

In EACH relevant host `server {}` block, replace existing access-log directives
with this directive (choose the existing protected log directory if different):

```nginx
access_log /var/log/nginx/bunyan-access.log bunyan_safe;
```

Also remove or replace raw `access_log` overrides in nested locations and any
second access-log/syslog destination in the same server. An explicit server log
overrides inherited HTTP logs; a second directive at the same level creates an
additional log and can leak the request. Apply a safe HTTP-level default too for
other/default servers if they receive Bunyan requests. Preserve all existing TLS,
proxy_pass, forwarding, authentication, rate limits, and real-IP trust settings.
Do not trust arbitrary `X-Forwarded-For` values just to improve log client addresses.
The container will normally record the reverse proxy's address; the host can
record the original peer, or an address restored by an existing trusted real-IP
configuration.

Run `sudo nginx -t` and privately inspect `sudo nginx -T` before an authorized
reload. Effective configuration output can contain unrelated secrets; do not
publish it. Confirm every receiving server and final internal-redirect location
uses only the safe format. After reload, use synthetic nonfunctional token URLs
and query values, then verify every access-log destination contains categories
and operational fields but none of those synthetic values. Check redirects and
error responses as well as successful requests. Retain log rotation, access
permissions, and the existing Ubuntu systemd scheduler.

## Validation

The PHPUnit static checks run without booting Laravel or accessing a database:

```sh
php artisan test --compact tests/Unit/NginxAccessLoggingTest.php
```

On a machine with Docker, build the reviewed web image and run its syntax/privacy
check in an isolated container. These commands do not publish images, use the
application database, or send emails:

```sh
docker build --target web -t bunyan-web:log-audit .
docker run --rm --network none --entrypoint /bin/sh \
  --mount "type=bind,source=$(pwd)/tests/nginx,target=/audit,readonly" \
  bunyan-web:log-audit /audit/check-access-logs.sh
```

CI runs the same check on its built `bunyan-web:ci` image. It validates the shipped
configuration with `nginx -t`, then exercises the shipped logging definitions
using a loopback-only server with synthetic requests and Laravel-style internal
redirects. It requires no PHP upstream. Native Nginx/Docker validation is not
claimed on a workstation where those tools are unavailable.

## Limits and rollout gates

- This policy protects ACCESS logs. Nginx error/debug logs can independently
  contain raw request lines, upstream URLs, and headers. Restrict their access and
  retention and audit error-log collectors, proxy/CDN/WAF logs, and APM separately.
  Native access-log formatting does not redact error-log messages. Do not disable
  security/error logging as a substitute for a reviewed end-to-end policy.
- Existing logs and rotated copies are not sanitized retroactively. Handle them
  through the approved incident/retention process; this change deletes no logs.
- Client addresses remain personal data; retain them only under the operational
  access/retention policy. Per-path and query analytics are intentionally lost.
- Keep `EMAIL_OUTBOX_ENABLED=false`. Host protection and a controlled real-email
  test remain prerequisites before automatic sending is considered.
