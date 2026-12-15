<?php /* #?ini charset="utf-8"?

# The kernel's content cache manager announces every change it clears the view cache for; these two
# listeners turn it into purges for the proxies and CDNs (exp_proxy_purge.ini).
[Event]
Listeners[]=content/cache@expProxyPurge::onContentCache
Listeners[]=content/cache/all@expProxyPurge::onCacheAll

# LiteSpeed's purge endpoint answers callers that are not signed in; it checks its token and address itself.
[RoleSettings]
PolicyOmitList[]=exp_proxy_purge/lspurge

*/ ?>
