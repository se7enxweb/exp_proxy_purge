<?php /* #?ini charset="utf-8"?

# The kernel's content cache manager announces every change it clears the view cache for; these two
# listeners turn it into purges for the proxies and CDNs (exp_proxy_purge.ini).
[Event]
Listeners[]=content/cache@expProxyPurge::onContentCache
Listeners[]=content/cache/all@expProxyPurge::onCacheAll

*/ ?>
