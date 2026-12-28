<?php /* #?ini charset="utf-8"?

# The kernel's content cache manager announces every change it clears the view cache for; these two
# listeners turn it into purges for the proxies and CDNs (exp_proxy_purge.ini).
[Event]
Listeners[]=content/cache@expProxyPurge::onContentCache
Listeners[]=content/cache/all@expProxyPurge::onCacheAll
# A removed or trashed page's own URLs, while they still exist (Exponential 6.0.15)
Listeners[]=content/location/remove@expProxyPurge::onLocationRemove
# A layout or a layout rule changed (extension explayouts): purges the pages of an Exponential Platform that reads the
# same layouts, when exp_proxy_purge.ini [PlatformSettings] LayoutTags asks for it
Listeners[]=explayouts/layout/change@expProxyPurgePlatform::onLayoutChange
Listeners[]=explayouts/rule/change@expProxyPurgePlatform::onRuleChange

# The same for console commands and cron parts, where [Event] is not read
[RunnableSettings]
Listeners[]=explayouts/layout/change@expProxyPurgePlatform::onLayoutChange
Listeners[]=explayouts/rule/change@expProxyPurgePlatform::onRuleChange

# LiteSpeed's purge endpoint answers callers that are not signed in; it checks its token and address itself.
[RoleSettings]
PolicyOmitList[]=exp_proxy_purge/lspurge

*/ ?>
