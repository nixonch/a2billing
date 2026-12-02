# Customer sign-in with Google, Apple and Microsoft

External sign-in is available only in the customer portal. Customers can still sign in with their username or email address and password, recover access to their account, or use standard registration. When a reseller adds a customer through `signup`, the portal uses the same form fields, processes the request and sends emails as before, and displays the result in the add-customer window.

On first sign-in with an unlinked external account, the portal checks the verified email address. If exactly one customer card matches, its status allows sign-in and it has no other account linked to that provider, the portal links the account and signs the customer in immediately. The portal sends no confirmation email. Automatic linking also works when self-registration is disabled. The duplicate check includes blocked cards and ignores case and surrounding spaces. Subsequent sign-ins use the saved external account identifier.

Google accounts qualify with a verified Gmail address or a verified Workspace address with the signed `hd` claim. Apple accounts qualify with a verified address, including a Private Relay address. The part before `@` must match the case on the card. A valid address at `outlook.com`, `hotmail.com`, `live.com` or `msn.com` in the `email` claim of a verified ID token for a personal Microsoft account qualifies even when `xms_edov` is absent. An explicit `xms_edov=false` leaves the address unverified. Customers with a Microsoft organizational account can link it from their profile after signing in. [Google email verification](https://developers.google.com/identity/gsi/web/guides/verify-google-id-token) · [Apple identity tokens](https://developer.apple.com/documentation/signinwithapple/receiving-a-users-identity-token) · [Microsoft claims](https://learn.microsoft.com/en-us/entra/identity-platform/optional-claims-reference)

When a new customer needs to register, the portal opens the SIGN UP tab. The provider supplies the name and email address for the form. The user enters any missing name and completes registration in that tab. They must select their country and time zone after returning from the provider. Selections made before authorization are discarded. The server validates both required fields and creates the `cc_card` record only after the user submits the form. When the provider verifies mailbox ownership (`email_verified_for_link=true`), that satisfies the email confirmation step. Other eligible addresses follow the standard registration settings. The administrator receives the usual new-account notification. SIP/IAX account creation and call plan assignment follow the existing process. Initial registration has no step to select or create subscriptions. The portal checks account status on subsequent sign-ins. External registration requires the original address from the token and a positive email verification result (`email_verified=true`). For Microsoft, that result comes from `xms_edov=true` or the personal-account rule above. Users whose address does not meet these requirements can use standard registration.

When activation is pending, the portal tells the customer that it sent a link to the registration address or that the account is awaiting administrator approval. For an active card, the server runs the standard sign-in process and sends the final email. After sign-in succeeds, the browser opens the account page `userinfo` immediately. If account linking fails, this page displays a one-time warning above the customer's details.

To link a provider manually, sign in as usual and open **MY PROFILE**. At the top of the form, Google, Apple and Microsoft each have a row with a **Link** or **Unlink** button and the linked account’s email address on the right. Authorization opens in the current tab and returns the customer to their profile. These buttons leave other form fields unsaved. After unlinking, the next sign-in can recreate the link if the address still meets the automatic linking requirements. Each customer can link one account per provider, and each external account can belong to only one customer.

## Self-registration and settings

The SIGN UP tab is the only entry point for self-registration. It sends a `POST` request to `signup` with `form_action=add`. The existing `fullname` field carries the first and last names. The other fields are `email`, `country` and `id_timezone`. The form opened on return from the provider also sends its identifier in `external` and a CSRF token. The server checks the identifier against the session before creating a card. Refreshing the page opens the ordinary SIGN UP form. The old `types` parameter no longer selects the form mode. Only users with the `ACX_DISTRIBUTION` reseller permission can access the extended registration form.

A guest request cannot set the reseller, subscription, call plan, group, currency, balance, status or additional contact details. The old `signup_service.php` page, the redirect to it and the registration step that created a subscription have been removed. Self-registration still returns errors and completion messages in the existing XML format. Resellers still use the extended HTML form and see the result in the add-customer window.

| Setting | Effect on self-registration |
| --- | --- |
| `signup.enable_signup` | Enables self-registration. Resellers have separate permission to create customers. |
| `signup.callplan_id_list`, `signup.group_id_list` | The server assigns the first call plan and the first group from the configured lists. |
| `signup.activated`, `signup.activatedbyuser` | With `activatedbyuser=0`, the portal sends the `signup` email to the registration address. The card stays at status `3` until the customer follows the link. The portal skips this step if the provider verified mailbox ownership or `activatedbyuser=1`. The customer then receives the `signupconfirmed` email. With `activated=1` the card becomes ACTIVE (`1`). With `activated=0` it stays NEW (`2`) until an administrator approves it. |
| `global.base_currency`, interface language `LANG` | The server assigns the currency. The SIGN UP form submits the current value of its `ui_language` selector. The server maps that value to `LANG`, stores it in the customer’s card record and uses it for the registration email. Changing the language in another tab does not override the language of the submitted form. |
| `signup.sip_account`, `iax_account`, `credit`, `typepaid`, `enableexpire`, `expirationdate`, `expiredays`, `runservice`, `simultaccess` | The server applies the existing account values and telephony settings. The customer does not submit them in the form. |
| `signup.field_*` | These settings control the extended fields on the reseller form. Self-registration always processes the first name, last name, email address, country and time zone. |

The `enable_captcha` setting applied to the old full guest registration form. The short registration form has never used it. Country and time zone validation, rate limiting, the GeoIP restriction on registration from China, and account status checks at sign-in still apply. The sign-in page uses GeoIP and the server’s time zone settings to preselect values. The server saves the values submitted in the form.

## Setup

The standard database update adds `oidc_signup` to the card. While email confirmation is pending, the card stores the token hash in `loginkey`. The `oidc_signup` field holds the provider details and a MAC binding the token to the card ID and original email. The email carries a random one-time token. Following the link creates the external identity and clears the pending data. Previously emailed OIDC links remain valid for their original card and address until used or replaced.

1. Install the dependencies from `common/lib/composer.json` using the project’s usual procedure. The portal uses `firebase/php-jwt` to verify tokens. The version constraint allows Composer to resolve a compatible package version on PHP 5.6. The current environment uses a newer version of the package.
2. Before starting the updated portal on an existing installation, go to `DataBase/mysql-5.x` from the project root and run `bash ./UPDATE-a2billing-nixonch.sh`. The script runs all of `UPDATE-a2billing-nixonch.sql`. Review the MySQL output for errors. [Database update instructions](../DataBase/mysql-5.x/README)

   For a new MySQL 8.x installation, use `DataBase/mysql-8.x/install-db.sh` to load `a2billing-install.sql` into an empty database. [Database installation instructions](../DataBase/mysql-8.x/INFO)

   After either procedure, verify that `cc_card_identity` exists and that `cc_card` has the fast sign-in columns `fastsignin_token` and `fastsignin_expires` and the password reset columns `password_reset_token` and `password_reset_expires`. In `cc_templatemail`, the `forgetpassword` template must use `$passwordreset$` in the body and omit `$password$` from the subject and body. The `signupconfirmed` template must use `$fastsignin$` in the body.

   The `cc_card_identity.fullname` column stores the name supplied by the provider. Existing links receive a name on the next successful sign-in that supplies one.
3. Register your application with each provider using exactly the same HTTPS callback URL, for example `https://billing.example.com/customer/oidc`. Use the actual path to your customer portal. The standard Apache rules allow the URL to omit the `.php` extension. The callback must resolve without redirecting to a different URL.
4. Copy the `[oidc]`, `[google]`, `[apple]` and `[microsoft]` sections into `/etc/a2billing.conf` from the [a2billing.conf template](../a2billing.conf). Set the callback URL and fill in the parameters for each provider you plan to use. Store the Apple private key outside the web root. Restrict access to the configuration file and key while allowing the PHP user to read them.

   ```ini
   [oidc]
   enabled = 0
   redirect_uri = "https://billing.example.com/customer/oidc"

   [google]
   enabled = 1
   client_id = "GOOGLE_CLIENT_ID"
   client_secret = "GOOGLE_CLIENT_SECRET"

   [apple]
   enabled = 1
   client_id = "APPLE_SERVICES_ID"
   team_id = "APPLE_TEAM_ID"
   key_id = "APPLE_KEY_ID"
   key_file = "/etc/a2billing/apple-signin.p8"

   [microsoft]
   enabled = 1
   client_id = "MICROSOFT_APPLICATION_ID"
   client_secret = "MICROSOFT_SECRET_VALUE"
   ```

5. In the admin interface, set `signup.urlcustomerinterface` to the trusted absolute HTTPS URL of the customer portal, for example `https://billing.example.com/customer/`. The portal uses this address to build activation, fast sign-in and password reset links. Then set `enabled = 1` in `[oidc]`. An HTTP portal URL disables OIDC even when `redirect_uri` uses HTTPS. In each provider section, `enabled` defaults to `1` when omitted. To disable an individual provider, set `enabled = 0` in its section. The sign-in and registration tabs show icons for all three providers. An icon becomes a link when the provider is enabled and its required parameters and callback URL are set. The page displays the icons without contacting the providers to check availability.

If `enabled` is missing from `[oidc]` or is set to `0`, the portal hides the entire set of icons and disables external sign-in, provider registration, account linking and unlinking for all providers. Customers can still sign in with their username or email address and password.

## Provider configuration

- **Google.** Create an OAuth client of type **Web application** and register the callback URL. Configure the app’s audience and publishing status. In testing mode, add test users. The portal requests only the `openid email profile` scopes. [Google OpenID Connect documentation](https://developers.google.com/identity/openid-connect/openid-connect).
- **Apple.** Enable Sign in with Apple for the App ID and configure the associated Services ID, website domain, Return URL and `.p8` key. Use the Services ID as `client_id`. The server generates the signed client secret during the code exchange, so there is no JWT string to renew in the configuration. Apple returns a cross-site POST. The handler first opens an intermediate page on the portal’s own domain, then continues with the existing session cookie. The user enters their name in the registration form if needed. To send mail to Apple Private Email Relay addresses, register the sender with Apple. [Configure your environment for Sign in with Apple](https://developer.apple.com/documentation/signinwithapple/configuring-your-environment-for-sign-in-with-apple).
- **Microsoft.** Register a web application that supports accounts from any organization and personal Microsoft accounts. Register the callback URL and enter the client secret’s **Value** in the configuration. The secret ID cannot be used here. The portal uses the `common` authority and checks the tenant and issuer against the token and signing key. For external registration, add `{"name":"email"}` to `optionalClaims.idToken` in the application manifest. For organizational accounts and personal accounts with addresses outside the Microsoft domains listed above, also add `{"name":"xms_edov"}`. Keep the existing claims. Tokens for these accounts must contain the address and `xms_edov=true`. For an organizational account, this claim verifies the domain, so the standard registration settings apply to the mailbox. For a personal account with an address on one of the Microsoft domains listed above, `xms_edov` may be absent. Configure the optional claims in the Microsoft application. An extra authorization URL parameter cannot replace this setting. [Microsoft OpenID Connect documentation](https://learn.microsoft.com/en-us/entra/identity-platform/v2-protocols-oidc), [optional claims reference](https://learn.microsoft.com/en-us/entra/identity-platform/optional-claims-reference) and [optional claims configuration](https://learn.microsoft.com/en-us/entra/identity-platform/optional-claims).

When disabling or moving a provider application, account for existing links. External identifiers are specific to the application and provider. Customers may need to sign in as usual and link their accounts again after you change applications.

## Verification

After configuring each provider, use a test account to link an external account, sign in with it and remove the link. Test registration with a country and time zone selected. With `activatedbyuser=0`, check that an organizational Microsoft account receives the activation link and that a provider-verified mailbox receives the final email. With `activated=0`, verify that the card stays NEW after email confirmation until an administrator approves it. Check that a blocked customer cannot sign in. Confirm that external registration rejects a changed or unverified email address and that standard registration follows its usual activation process. Test Apple separately in a browser using `SameSite=Lax`, and test Microsoft with both a personal and an organizational account.

Signed test tokens and an isolated database cover only part of the flow. Also test the actual provider applications and the browser’s return to the portal after authorization.
