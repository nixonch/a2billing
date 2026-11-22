<?php

define("SMTP_SERVER", isset($A2B->config['global']['smtp_server']) ? $A2B->config['global']['smtp_server'] : null);
define("SMTP_HOST", isset($A2B->config['global']['smtp_host']) ? $A2B->config['global']['smtp_host'] : null);
define("SMTP_USERNAME", isset($A2B->config['global']['smtp_username']) ? $A2B->config['global']['smtp_username'] : null);
define("SMTP_PASSWORD", isset($A2B->config['global']['smtp_password']) ? $A2B->config['global']['smtp_password'] : null);
define("SMTP_PORT", isset($A2B->config['global']['smtp_port']) ? $A2B->config['global']['smtp_port'] : '25');
define("SMTP_SECURE", isset($A2B->config['global']['smtp_secure']) ? $A2B->config['global']['smtp_secure'] : null);
define("MAIL_FROM", isset($A2B->config['global']['mail_from']) ? $A2B->config['global']['mail_from'] : '');
define("ADMIN_EMAIL", isset($A2B->config['global']['admin_email']) ? $A2B->config['global']['admin_email'] : null);
