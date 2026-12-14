# Changelog

## 1.0.0

- Added: purges for reverse proxies and CDNs on every content change, from the kernel's `content/cache` and
  `content/cache/all` events, with the kernel's own purge tags and tag header and the URLs of the changed nodes
  (their current alias and, after a rename or move, the old one).
- Added: drivers for Varnish (xkey PURGE, BAN, URL PURGE, several servers, auth header), nginx (cache purge module,
  refresh request, local command for a microcache), generic HTTP (method and URL template) and Cloudflare (URLs, tags
  and prefixes where the plan allows, token from a 0600 file).
- Added: one de-duplicated batch per request sent at its end; a queue and the cron part `exp_proxy_purge` for large
  batches, failed sends and local commands; timeouts, retries and a log.
- Added: console commands `ext:exp_proxy_purge:purge`, `:test`, `:status` and `:queue`, with `--dry-run`.
- Added: the admin status page `exp_proxy_purge/status` (read only) and the policy function `exp_proxy_purge/status`.
