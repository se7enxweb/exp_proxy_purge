{* exp_proxy_purge/status: the purge drivers and their checks, the queue, the last sends and the log. Read only
   (GET); purges are sent by publishing and by the console commands. Uses the shared admin components only
   (components.css): no inline CSS, no script. Tokens are never shown, only the files they are read from. *}

<div class="context-block a4-page">

<div class="box-header"><div class="box-ml">
<h1 class="context-title">{'Proxy and CDN purge'|i18n( 'exp_proxy_purge' )}</h1>
</div></div>

<div class="box-bc"><div class="box-ml"><div class="box-content">

<p class="a4-intro">{'When content changes, the pages that show it are purged from the reverse proxies and CDNs listed here, with the same purge tags the pages were served with. Sends are collected per request and made once at its end; large batches and local commands go to the queue the cron part exp_proxy_purge sends.'|i18n( 'exp_proxy_purge' )}</p>

<section class="a4-card" aria-labelledby="epp-general-title">
    <div class="a4-card-head"><h2 class="a4-h2" id="epp-general-title">{'General'|i18n( 'exp_proxy_purge' )}</h2></div>
    <div class="a4-card-body">
    <dl class="a4-facts is-rows">
        <dt>{'Purging'|i18n( 'exp_proxy_purge' )}</dt>
        <dd>{if $enabled}<span class="a4-tag is-ok">{'enabled'|i18n( 'exp_proxy_purge' )}</span>{else}<span class="a4-tag is-warn">{'disabled'|i18n( 'exp_proxy_purge' )}</span>{/if}</dd>
        <dt>{'A content change purges'|i18n( 'exp_proxy_purge' )}</dt>
        <dd>{if eq( $change_purges, 'tags' )}{'the changed nodes, objects and parents (tags) and their URLs'|i18n( 'exp_proxy_purge' )}{else}{'every page (ez-all) and the changed URLs'|i18n( 'exp_proxy_purge' )}{/if}</dd>
        <dt>{'Tag header of the pages'|i18n( 'exp_proxy_purge' )}</dt>
        <dd>{if $tag_header}<code class="a4-code">{$tag_header|wash}</code>{else}{'none (httpcache.ini TagHeader is disabled): tag purges cannot match'|i18n( 'exp_proxy_purge' )}{/if}</dd>
        <dt>{'Site URLs'|i18n( 'exp_proxy_purge' )}</dt>
        <dd>{if $site_urls|count}{foreach $site_urls as $epp_url}<code class="a4-code">{$epp_url|wash}</code> {/foreach}{else}{'none: URL purges are not built'|i18n( 'exp_proxy_purge' )}{/if}</dd>
        <dt>{'Queued for the cron part'|i18n( 'exp_proxy_purge' )}</dt>
        <dd>{$queue_count|wash}</dd>
    </dl>
    </div>
</section>

<section class="a4-card" aria-labelledby="epp-drivers-title">
    <div class="a4-card-head"><h2 class="a4-h2" id="epp-drivers-title">{'Drivers'|i18n( 'exp_proxy_purge' )}</h2></div>
    <div class="a4-card-body">
    {if $drivers|count|eq( 0 )}
    <p class="a4-empty">{'No driver is configured (exp_proxy_purge.ini [GeneralSettings] Drivers[]).'|i18n( 'exp_proxy_purge' )}</p>
    {/if}
    {foreach $drivers as $epp_driver}
    <h3 class="a4-h3">{$epp_driver.name|wash} <span class="a4-tag">{$epp_driver.type|wash}</span> {if $epp_driver.problems|count}<span class="a4-tag is-bad">{'needs attention'|i18n( 'exp_proxy_purge' )}</span>{else}<span class="a4-tag is-ok">{'ready'|i18n( 'exp_proxy_purge' )}</span>{/if}</h3>
    {if $epp_driver.problems|count}
    <ul>
    {foreach $epp_driver.problems as $epp_problem}<li class="a4-bad-text">{$epp_problem|wash}</li>{/foreach}
    </ul>
    {/if}
    {if $epp_driver.sends_now|not}<p class="a4-meta">{'Runs from the cron part and the console only; web requests queue for it.'|i18n( 'exp_proxy_purge' )}</p>{/if}
    <dl class="a4-facts is-rows">
    {foreach $epp_driver.settings as $epp_key => $epp_value}
        <dt>{$epp_key|wash}</dt><dd><code class="a4-code">{$epp_value|wash}</code></dd>
    {/foreach}
    </dl>
    {/foreach}
    </div>
</section>

<section class="a4-card" aria-labelledby="epp-sends-title">
    <div class="a4-card-head"><h2 class="a4-h2" id="epp-sends-title">{'Last sends'|i18n( 'exp_proxy_purge' )}</h2></div>
    <div class="a4-card-body">
    {if $entries|count|eq( 0 )}
    <p class="a4-empty">{'Nothing was sent yet.'|i18n( 'exp_proxy_purge' )}</p>
    {else}
    <div class="a4-table-wrap" role="region" aria-labelledby="epp-sends-title" tabindex="0">
    <table class="a4-table list">
        <thead><tr>
            <th scope="col">{'Time'|i18n( 'exp_proxy_purge' )}</th>
            <th scope="col">{'Driver'|i18n( 'exp_proxy_purge' )}</th>
            <th scope="col">{'What'|i18n( 'exp_proxy_purge' )}</th>
            <th scope="col">{'Requests'|i18n( 'exp_proxy_purge' )}</th>
            <th scope="col">{'Result'|i18n( 'exp_proxy_purge' )}</th>
        </tr></thead>
        <tbody>
        {foreach $entries as $epp_entry}
        <tr>
            <td class="a4-nowrap">{$epp_entry.date|wash}<br /><span class="a4-meta">{$epp_entry.sapi|wash}, {$epp_entry.ms|wash} ms</span></td>
            <td>{$epp_entry.driver|wash} <span class="a4-meta">{$epp_entry.type|wash}</span></td>
            <td><code class="a4-code">{$epp_entry.summary|wash}</code>
                <ul>{foreach $epp_entry.detail as $epp_req}<li><code class="a4-code">{$epp_req.method|wash} {$epp_req.url|wash}</code> {$epp_req.status|wash}</li>{/foreach}{if $epp_entry.more|gt( 0 )}<li class="a4-meta">{"and %count more"|i18n( "exp_proxy_purge", "", hash( "%count", $epp_entry.more ) )}</li>{/if}</ul></td>
            <td class="a4-num">{$epp_entry.requests|wash}</td>
            <td>{if eq( $epp_entry.ok, $epp_entry.requests )}<span class="a4-tag is-ok">{'OK'|i18n( 'exp_proxy_purge' )}</span>{else}<span class="a4-tag is-bad">{$epp_entry.ok|wash}/{$epp_entry.requests|wash}</span>{/if}</td>
        </tr>
        {/foreach}
        </tbody>
    </table>
    </div>
    {/if}
    </div>
</section>

<section class="a4-card" aria-labelledby="epp-log-title">
    <div class="a4-card-head"><h2 class="a4-h2" id="epp-log-title">{'Log'|i18n( 'exp_proxy_purge' )}</h2></div>
    <div class="a4-card-body">
    {if $log_lines|count}
    <pre class="a4-pre">{foreach $log_lines as $epp_line}{$epp_line|wash}{delimiter}&#10;{/delimiter}{/foreach}</pre>
    {else}
    <p class="a4-empty">{'The log is empty.'|i18n( 'exp_proxy_purge' )}</p>
    {/if}
    <p class="a4-meta">{'Purge by hand or test the drivers from the console: ./console ext:exp_proxy_purge:purge --node=2 --dry-run, ./console ext:exp_proxy_purge:test.'|i18n( 'exp_proxy_purge' )}</p>
    </div>
</section>

</div></div></div>

</div>
