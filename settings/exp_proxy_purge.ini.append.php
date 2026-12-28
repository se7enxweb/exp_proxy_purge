<?php /* #?ini charset="utf-8"?

# exp_proxy_purge: tells the reverse proxies and CDNs in front of the site what changed when content
# is published, moved, hidden or removed. Put your own values in settings/override/exp_proxy_purge.ini.append.php
# (or a siteaccess), never in this file. See doc/USAGE.md.

[GeneralSettings]
# enabled or disabled. While disabled nothing is collected, sent or queued.
Enabled=disabled

# The drivers to send through, each the name of a [Driver_<name>] group below.
Drivers[]
#Drivers[]=varnish
#Drivers[]=nginx
#Drivers[]=cdn

# What a content change purges:
#   inherit - what the kernel's own HTTP cache purges (httpcache.ini [HttpCacheSettings] ContentChangePurges)
#   tags    - the changed nodes, objects and parents (tags l, pl, rl, c, r, dq) and the URLs of the changed nodes
#   all     - every page (tag ez-all; URL-only drivers purge each SiteUrls[] host where they can) and the URLs
ChangePurges=inherit

# The response header the pages carry their purge tags in. inherit reads httpcache.ini [HttpCacheSettings]
# TagHeader through the kernel, so the tags sent here are the tags the pages were served with. Give a header
# name when something else adds it, or disabled.
TagHeader=inherit

# The public base URLs of the site (scheme and host, no trailing slash). URL purges are built on each.
SiteUrls[]
#SiteUrls[]=https://www.example.com

# The siteaccess PathPrefix of the public site (site.ini [SiteAccessSettings] PathPrefix): removed from the
# URL aliases inside it. Aliases outside it (PathPrefixExclude trees) are used whole.
PathPrefix=

# The node shown at "/" (the root of the public site); 0 when the PathPrefix node is the root.
RootNodeID=0
# Only nodes inside these subtrees (node IDs) get URLs on SiteUrls[]; empty: every node.
Subtrees[]
# More public sites of this installation (other hosts with another PathPrefix, front page or part of the tree,
# e.g. a blog siteaccess next to the main site): each the name of a [Site_<name>] group holding its own SiteUrls[],
# PathPrefix, RootNodeID and Subtrees[] (meaning as above). A change purges its URLs on every site it belongs to.
Sites[]
#Sites[]=blog

# Other URLs of each node purged too, newest first: the alias it had before a rename or move (the proxy
# still holds the page under it), translations and custom aliases. 0 purges the current alias only.
HistoryUrlsPerNode=5

# Most nodes of one change whose URLs are purged (a change to a node with many relations names many).
MaxNodeUrls=200

# A web request whose batch holds more items than this queues it for the cron part instead of sending it.
# 0 always sends at once.
QueueThreshold=50

# A send that failed is queued once more for the cron part (enabled) or only logged (disabled).
QueueFailures=enabled

# Queue entries older than this many seconds are dropped by the cron part. 0 keeps them.
MaxQueueAge=86400

# Log file in var/log/ (disabled for none). Never contains a token.
LogFile=exp_proxy_purge.log

# Sends kept for the status page (exp_proxy_purge/status).
StatusEntries=30

# Failed sends in a row of one driver after which the log gets an ALERT line and the status page a warning. Publishing
# never waits for a purge: failed purges are queued and retried by the cron part. 0: no alert.
AlertAfterFailures=5

# An Exponential Platform (4.6 or later) next to this installation that shows the layouts made here, read from the same
# database (netgen_layouts: storage: auto or exponential in its configuration).
[PlatformSettings]
# enabled: a published, unpublished or deleted layout purges the Platform's pages with it (tags ngl-layout-<uuid> and
# ngl-origin-layout-<uuid>; a shared layout also the pages of every layout that shows its zones), and a changed layout
# rule every page of the Platform that gets its layout from the rules (tag ngl-rules), as any of them may get another
# one. The tags go to every driver of [GeneralSettings] Drivers[]: add one for the cache in front of the Platform, see
# the [Driver_platform] examples. disabled (default): layout changes purge nothing; right without such a Platform.
LayoutTags=disabled
# The number the Platform puts in front of its tags: empty for its first repository (ibexa: repositories:), 1 for the
# second, 2 for the third ...
TagPrefix=

#[Site_blog]
#SiteUrls[]
#SiteUrls[]=https://blog.example.com
#PathPrefix=Blogs/Team
#RootNodeID=0
#Subtrees[]
#Subtrees[]=113930

[HttpSettings]
# Seconds to connect and seconds for the whole request.
ConnectTimeout=2
Timeout=3
# Extra attempts after a network error, a 429 or a 5xx answer, and the pause before the first (it grows with each).
Retries=2
RetryDelayMs=200
# Check TLS certificates (disabled only for a proxy on 127.0.0.1 with a self-signed certificate).
VerifyTLS=enabled

[DriverSettings]
# Driver type => class. A driver of your own extends expProxyPurgeDriver and is added here.
Types[]
Types[varnish]=expProxyPurgeVarnishDriver
Types[nginx]=expProxyPurgeNginxDriver
Types[http]=expProxyPurgeHttpDriver
Types[cloudflare]=expProxyPurgeCloudflareDriver
Types[litespeed]=expProxyPurgeLitespeedDriver

# Examples. Copy a group to your override, rename it, and add its name to Drivers[].

#[Driver_varnish]
#Type=varnish
## Every Varnish server; each gets every request.
#Servers[]
#Servers[]=http://127.0.0.1:6081
## xkey (xkey vmod, PURGE with the tags in TagRequestHeader), ban (BAN with a regex on the page's tag header), none
#TagMode=xkey
#TagMethod=PURGE
#TagRequestHeader=xkey-purge
#TagsPerRequest=50
#BanMethod=BAN
#BanHeader=X-Ban-Tags
## space (xkey) or comma (the Symfony reverse proxy of a Platform) between the tags of a request
#TagSeparator=space
## The Host of the tag requests, for a server that answers for several sites. Empty: the host of Servers[]
#TagHost=
## PURGE each changed URL too (enabled) or tags only (disabled)
#UrlPurges=enabled
#UrlMethod=PURGE
## An auth header the VCL checks; its value is read from a file of mode 0600
#AuthHeaderName=X-Purge-Token
#AuthHeaderValueFile=/etc/exponential/varnish-purge.token

## The Varnish in front of an Exponential Platform, with the VCL the Platform ships (PURGEKEYS, xkey). xkey-purge
## removes the pages at once; xkey-softpurge lets Varnish answer once more with the old page while it fetches the new.
#[Driver_platform]
#Type=varnish
#Servers[]
#Servers[]=http://127.0.0.1:6081
#TagMethod=PURGEKEYS
#TagRequestHeader=xkey-purge
#UrlPurges=disabled
## The Platform's http_cache: varnish_invalidate_token, in a file of mode 0600; not needed when the VCL's ACL has this host
#AuthHeaderName=X-Invalidate-Token
#AuthHeaderValueFile=/etc/exponential/platform-purge.token

## A Platform without Varnish: its own Symfony reverse proxy (http_cache: purge_type: local). It takes purges from
## 127.0.0.1 and ::1 only, so Servers[] is the web server on this machine and TagHost the Platform's host name.
#[Driver_platform]
#Type=varnish
#Servers[]
#Servers[]=http://127.0.0.1
#TagHost=platform.example.com
#TagMethod=PURGE
#TagRequestHeader=X-Cache-Tags
#TagSeparator=comma
#UrlPurges=disabled

#[Driver_nginx]
#Type=nginx
## purge (proxy_cache_purge module), refresh (stock nginx, proxy_cache_bypass on RefreshHeader) or command
#Mode=purge
#Servers[]
#Servers[]=http://127.0.0.1
## purge: the method (PURGE in the same location, GET for a separate purge location) and that location's prefix
#PurgeMethod=PURGE
#PurgeLocation=
## purge: send a prefix as <path>* (module builds that accept a trailing wildcard)
#PrefixWildcard=disabled
## refresh: the header nginx bypasses the cache on
#RefreshHeader=X-Exp-Refresh
## command: run per URL ({host}, {path}, {url} are shell-quoted), and per host for "everything"; only from the
## cron part and the console, never inside a web request
#Command=
#AllCommand=
#CommandTimeout=20

#[Driver_litespeed]
#Type=litespeed
## header (default): the publish's own response carries X-LiteSpeed-Purge; cron parts, the console and anything the
##                   header cannot reach (another host) go over HTTP to the purge endpoint, automatically
## both: header and HTTP always;  http: HTTP only
#Delivery=header
## The LiteSpeed listener the HTTP purges go through (with the Host of each SiteUrls[] entry). Empty: the site URLs.
#Servers[]
#Servers[]=http://127.0.0.1:80
## The purge endpoint on the site (the module view exp_proxy_purge/lspurge, with the siteaccess prefix if any)
#PurgePath=/exp_proxy_purge/lspurge
## A file of mode 0600 holding a random token; the endpoint refuses a purge without it. Never the token itself.
#TokenFile=/etc/exponential/litespeed-purge.token
## endpoint (URLs through the endpoint, as the header) or PURGE (the PURGE method; the server's access control must
## trust the sender: accessControl allow ..., 127.0.0.1T)
#UrlMethod=endpoint
## Purge URLs too (enabled) or tags only (disabled)
#UrlPurges=enabled
## stale purges: the next visitor gets the old copy once while the page is rendered again (Varnish's grace)
#Stale=disabled
## The tag prefix: inherit (the kernel's httpcache.ini [LiteSpeedSettings] TagPrefix), none, or a value
#TagPrefix=inherit

#[Driver_cdn]
#Type=cloudflare
#ZoneId=
## A file of mode 0600 holding an API token with the Zone, Cache Purge permission. Never the token itself.
#TokenFile=/etc/exponential/cloudflare-purge.token
## Purge by Cache-Tag (needs a plan with purge by tag and httpcache.ini TagHeader=Cache-Tag); disabled purges URLs
#TagPurge=disabled
## Purge by prefix, and "everything" as the SiteUrls[] prefixes
#PrefixPurge=disabled
## Purge the whole zone on "everything" (other hosts of the zone too)
#PurgeEverything=disabled
#ItemsPerRequest=30
#ApiBase=https://api.cloudflare.com/client/v4

#[Driver_hook]
#Type=http
#Method=POST
#UrlTemplate=https://purge.example.com/api/purge
## batch (one request), tag (one per tag) or url (one per URL)
#Each=batch
## json, none, or a template ({tags} {tag} {url} {host} {path})
#Body=json
#TagSeparator=,
#Headers[]
#Headers[]=X-Site: www
#AuthHeaderName=Authorization
#AuthHeaderValueFile=/etc/exponential/purge-hook.secret

[LiteSpeedSettings]
# Addresses the purge endpoint (exp_proxy_purge/lspurge) answers; every other caller gets 403. The token is checked
# too. Behind a proxy that hides the caller (PHP-FPM or Velocity behind LiteSpeed) every caller looks local: the
# token is then the guard.
PurgeAllowedAddresses[]
PurgeAllowedAddresses[]=127.0.0.1
PurgeAllowedAddresses[]=::1

# The cross-user check of the cron part: each CheckUrls[] page (default: each SiteUrls[] front page) is asked twice
# without any cookie; when a CheckMarkers[] text (found only on a signed-in visitor's page) is in it, the kill switch
# goes on. enabled or disabled.
Check=enabled
CheckUrls[]
CheckMarkers[]
CheckMarkers[]=/user/logout

*/ ?>
