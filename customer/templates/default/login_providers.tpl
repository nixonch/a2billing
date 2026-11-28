{if !empty($oidc_providers)}
          <div class="login-providers">
            <div class="login-providers-title">{$providers_title|escape:'html'}</div>
            <div class="login-provider-icons">
{foreach $oidc_providers as $provider => $label}
              <a{if isset($oidc_available_providers[$provider])} target="_top" href="oidc?provider={$provider|escape:'url'}"{/if} title="{$label|escape:'html'}" aria-label="{$providers_title|escape:'html'} {$label|escape:'html'}">
{if $provider == 'google'}
                <svg viewBox="0 0 48 48" aria-hidden="true" focusable="false">
                  <path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>
                  <path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6C44.4 38.03 46.98 31.86 46.98 24.55z"/>
                  <path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24s.92 7.54 2.56 10.78l7.97-6.19z"/>
                  <path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.91-5.8l-7.73-6c-2.15 1.45-4.92 2.3-8.18 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>
                </svg>
{elseif $provider == 'apple'}
                <svg viewBox="0 0 24 24" fill="#fff" aria-hidden="true" focusable="false">
                  <path d="M17.05 12.536c.031 3.113 2.731 4.149 2.761 4.162-.023.073-.431 1.476-1.422 2.925-.857 1.253-1.747 2.501-3.148 2.527-1.377.025-1.82-.817-3.395-.817-1.574 0-2.066.791-3.37.842-1.352.051-2.382-1.355-3.246-2.604-1.766-2.553-3.116-7.213-1.304-10.359.9-1.562 2.507-2.552 4.251-2.578 1.328-.025 2.582.894 3.395.894.812 0 2.337-1.106 3.934-.944.669.028 2.546.27 3.751 2.033-.097.06-2.239 1.304-2.207 3.919zM14.46 4.897c.718-.869 1.2-2.079 1.068-3.282-1.035.041-2.287.69-3.03 1.559-.665.769-1.247 2-1.09 3.179 1.154.089 2.334-.587 3.052-1.456z"/>
                </svg>
{elseif $provider == 'microsoft'}
                <svg viewBox="0 0 21 21" aria-hidden="true" focusable="false">
                  <path fill="#F25022" d="M0 0h10v10H0z"/>
                  <path fill="#7FBA00" d="M11 0h10v10H11z"/>
                  <path fill="#00A4EF" d="M0 11h10v10H0z"/>
                  <path fill="#FFB900" d="M11 11h10v10H11z"/>
                </svg>
{/if}
              </a>
{/foreach}
            </div>
          </div>
{/if}
