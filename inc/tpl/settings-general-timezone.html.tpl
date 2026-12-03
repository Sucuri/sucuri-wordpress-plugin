
<div class="sucuriscan-panel">
    <h3 class="sucuriscan-title">{{Timezone Override}}</h3>

    <div class="inside">
        <p>{{Every date and time shown by the plugin, including the last logins, the audit logs, reports and email alerts, uses the timezone selected in the WordPress general settings. Choose UTC or a fixed offset here only if you want the plugin to use a different timezone than the rest of the site. Fixed offsets do not follow daylight saving time.}}</p>

        <form action="%%SUCURI.URL.Settings%%" method="post">
            <input type="hidden" name="sucuriscan_page_nonce" value="%%SUCURI.PageNonce%%" />
            <fieldset class="sucuriscan-clearfix">
                <label>{{Timezone:}}</label>
                <select name="sucuriscan_timezone" data-cy="sucuriscan_timezone_select">
                    %%%SUCURI.Timezone.Dropdown%%%
                </select>
                <button type="submit" class="button button-primary" data-cy="sucuriscan_timezone_submit">{{Submit}}</button>
                <span><em>(%%SUCURI.Timezone.Example%%)</em></span>
            </fieldset>
        </form>
    </div>
</div>
