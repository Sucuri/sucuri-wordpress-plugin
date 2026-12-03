
<script type="text/javascript">
    /* global jQuery */
    /* jshint camelcase: false */
    jQuery(document).ready(function ($) {
        var sucuriscanSiteCheckLinks = function (target, links) {
            if (!links || typeof links !== 'object' || $.isEmptyObject(links)) {
                $(target).html('<div class="sucuriscan-panel"><em>{{No data available}}</em></div>');
                return;
            }

            var $tbody = $('<tbody>');

            /* URLs come from the scanned page: set them as text/attributes, do not concatenate HTML */
            $.each(links, function (_, href) {
                var $cell = $('<td>', {class: 'sucuriscan-monospace', text: href});

                if (/^https?:\/\//i.test(href)) {
                    $cell = $('<td>').append($('<a>', {
                        href: href,
                        target: '_blank',
                        rel: 'noopener noreferrer',
                        class: 'sucuriscan-monospace',
                        text: href
                    }));
                }

                $tbody.append($('<tr>').append($cell));
            });

            $(target).html($('<table>', {class: 'wp-list-table widefat sucuriscan-table'}).html($tbody));
        };

        $.post('%%SUCURI.AjaxURL.Dashboard%%', {
            action: 'sucuriscan_ajax',
            sucuriscan_page_nonce: '%%SUCURI.PageNonce%%',
            sucuriscan_sitecheck_refresh: '%%SUCURI.SiteCheck.Refresh%%',
            form_action: 'malware_scan',
        }, function (data) {
            $('#sucuriscan-title-iframes').html(data.iframes.title);
            $('#sucuriscan-title-links').html(data.links.title);
            $('#sucuriscan-title-scripts').html(data.scripts.title);

            sucuriscanSiteCheckLinks('#sucuriscan-tabs-iframes', data.iframes.content);
            sucuriscanSiteCheckLinks('#sucuriscan-tabs-links', data.links.content);
            sucuriscanSiteCheckLinks('#sucuriscan-tabs-scripts', data.scripts.content);

            $('#sucuriscan-malware').html(data.malware);
            $('#sucuriscan-blocklist').html(data.blocklist);
            $('#sucuriscan-recommendations').html(data.recommendations);
        });
    });
</script>

<div class="sucuriscan-tabs">
    <ul class="sucuriscan-clearfix sucuriscan-tabs-buttons">
        <li><a href="%%SUCURI.URL.Dashboard%%#auditlogs">{{Audit Logs}}</a></li>
        <li><a href="%%SUCURI.URL.Dashboard%%#iframes" id="sucuriscan-title-iframes">Loading...</a>
        </li>
        <li><a href="%%SUCURI.URL.Dashboard%%#links" id="sucuriscan-title-links">Loading...</a>
        </li>
        <li><a href="%%SUCURI.URL.Dashboard%%#scripts" id="sucuriscan-title-scripts">Loading...</a>
        </li>
    </ul>

    <div class="sucuriscan-tabs-containers">
        <div id="sucuriscan-tabs-auditlogs">
            %%%SUCURI.AuditLogs%%%
        </div>

        <div id="sucuriscan-tabs-iframes">
            <div class="sucuriscan-panel">Loading...</div>
        </div>

        <div id="sucuriscan-tabs-links">
            <div class="sucuriscan-panel">Loading...</div>
        </div>

        <div id="sucuriscan-tabs-scripts">
            <div class="sucuriscan-panel">Loading...</div>
        </div>
    </div>
</div>