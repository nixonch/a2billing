<article class="signup-card">
    <header>
        <h1>{gettext('Customer card')}</h1>
        <strong>{$print_customer_card.name|escape:'html'}</strong>
        {$print_customer_card.email|escape:'html'}
        {if $print_customer_card.address != '' || $print_customer_card.zipcode != '' ||
            $print_customer_card.city != '' || $print_customer_card.state != '' || $print_customer_card.country != ''}
            <div class="signup-card-contact">
                <span>{gettext('ADDRESS')}</span>
                <div>{$print_customer_card.address|escape:'html'}</div>
                <div>{$print_customer_card.zipcode|escape:'html'} {$print_customer_card.city|escape:'html'}</div>
                <div>{$print_customer_card.state|escape:'html'}</div>
                <div>{$print_customer_card.country|escape:'html'}</div>
            </div>
        {/if}
        {if $print_customer_card.phone != ''}
            <div class="signup-card-contact">
                <span>{gettext('PHONE NUMBER')}</span>
                {$print_customer_card.phone|escape:'html'}
            </div>
        {/if}
    </header>
    <dl>
        <div class="signup-card-number">
            <dt>{gettext('CARD NUMBER')}</dt>
            <dd>{$print_customer_card.cardnumber|escape:'html'}</dd>
        </div>
        <div>
            <dt>{gettext('Username')}</dt>
            <dd>{$print_customer_card.login|escape:'html'}</dd>
        </div>
        {if isset($print_customer_card.password)}
        <div>
            <dt>{gettext('Password')}</dt>
            <dd>{$print_customer_card.password|escape:'html'}</dd>
        </div>
        {/if}
    </dl>
    <footer>{gettext('Sign in')} <span>{$print_customer_card.portal|escape:'html'}</span></footer>
</article>
