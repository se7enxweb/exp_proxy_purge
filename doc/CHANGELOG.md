# Changelog

## 1.0.1

- Fixed: the Varnish driver's `TagMode=ban` sent a ban expression with spaces in it (`(^|[ ,])…([ ,]|$)`).
  Varnish ends a ban argument at the first space, quoting does not help, so every tag ban failed with "Regex compile
  error" (seen on Varnish 7.7). The separators are now written `[[:space:],]`, which matches the same tags separated
  by spaces or commas, and the expression holds no space. Verified against Varnish 7.7: the 1.0.0 expression is
  refused, the 1.0.1 expression bans exactly the objects carrying the tag.
- Updated: the VCL example in `doc/USAGE.md` refuses ban headers with a space, reports ban errors with
  `std.ban_error()`, and points to the complete reference VCL Exponential ships in `share/varnish/default.vcl`.
- Added: regression tests: the generated ban headers hold no space, and the tag expression matches tags separated by
  a space, a comma, a comma and a space, or a tab, as whole words only.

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
