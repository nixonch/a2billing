# Upgrading A2Billing from PHP 5.6/7.x to PHP 8.5

Administrator procedure. The example starts with PHP 5.6/7.x and MySQL 5.5.x. The result is PHP 8.5.12 for Apache/suPHP, AGI, cron and callback, current `master`, updated Composer packages and the A2Billing schema. MySQL remains on 5.5.x; its server upgrade is a separate procedure.

Commands use `/var/www/billing/`, project owner `billing` and Asterisk account `asterisk`. Substitute your local values. Run commands in order in one root Bash session; builds use `runuser` without root privileges. Access to GitHub, official source download sites and the RPM repositories for your Fedora release must work.

The estimated applicability range is legacy Fedora 23–29 x86_64 with systemd, Apache 2.4 + suPHP, GCC 5.3+ with C11 and glibc 2.22+. This describes prerequisites, not testing of every release. EOL releases need archived Fedora repositories: https://archives.fedoraproject.org/pub/archive/fedora/linux/. Development package names may vary; libzip 1.3.1 and 1.7.0 are unsuitable. PHP requirements: https://www.php.net/manual/en/install.unix.source.php.

Install PHP alongside the existing version in an unused `/usr/local/php-8.5.12`. Keep each source tree in `/usr/src/<package>-<version>/` and each manual library installation in `/usr/local/<package>-<version>`. Retain existing versions; do not create additional backup copies. System libraries remain managed by RPM; no global `LD_LIBRARY_PATH` or replacement libraries in `/usr/lib64` are needed.

The project must already work with Apache/suPHP and Asterisk. Switching below assumes administrator-managed `/usr/bin/php` and `/usr/bin/php-cgi` links. If RPM owns those paths, first transition the handler to the manual installation through the package manager. Do not overwrite RPM files with links.

## 1. Build and install dependencies

Distribute this guide together with the adjacent [libssh2 1.11.1 security patch](libssh2-1.11.1-security.patch).

`prepare_source` downloads an archive, verifies SHA256, extracts a separate source tree and assigns it to the build account. Target directories must be unused. If a package is already installed at these paths, check its version and library linkage rather than reinstalling over it.

```bash
set -euo pipefail
umask 022
unset PHPRC PHP_INI_SCAN_DIR LD_LIBRARY_PATH LD_PRELOAD PKG_CONFIG_PATH PKG_CONFIG_LIBDIR CC CFLAGS CPPFLAGS LDFLAGS

dnf install gcc gcc-c++ make autoconf automake libtool pkgconfig patch \
  curl tar xz diffutils perl perl-IPC-Cmd perl-Time-Piece perl-Math-BigInt \
  perl-Test-Harness perl-Test-Simple libpng-devel libjpeg-turbo-devel \
  freetype-devel oniguruma-devel bzip2-devel libtidy-devel readline-devel \
  GeoIP-devel libgcrypt-devel libunistring-devel openldap-devel \
  cyrus-sasl-devel krb5-devel libzip-devel ca-certificates

PHP85_LIBS=/usr/local/libxslt-1.1.45/lib:/usr/local/libxml2-2.15.4/lib:/usr/local/curl-8.23.0/lib:/usr/local/openssl-3.5.9/lib:/usr/local/zlib-1.4/lib:/usr/local/nghttp2-1.71.0/lib:/usr/local/libidn2-2.3.8/lib:/usr/local/libpsl-0.23.1/lib:/usr/local/libssh2-1.11.1/lib
PHP85_PC=/usr/local/libxslt-1.1.45/lib/pkgconfig:/usr/local/libxml2-2.15.4/lib/pkgconfig:/usr/local/curl-8.23.0/lib/pkgconfig:/usr/local/openssl-3.5.9/lib/pkgconfig:/usr/local/zlib-1.4/lib/pkgconfig:/usr/local/nghttp2-1.71.0/lib/pkgconfig:/usr/local/libidn2-2.3.8/lib/pkgconfig:/usr/local/libpsl-0.23.1/lib/pkgconfig:/usr/local/libssh2-1.11.1/lib/pkgconfig:/usr/lib64/pkgconfig:/usr/share/pkgconfig

prepare_source() {
  test ! -e "/usr/src/$1"
  test ! -e "/usr/local/$1"
  curl --fail --location --output "/usr/src/$2" "$4"
  printf '%s  %s\n' "$3" "/usr/src/$2" | sha256sum -c -
  install -d -m 0755 "/usr/src/$1"
  tar -xf "/usr/src/$2" --strip-components=1 -C "/usr/src/$1"
  chown -R billing:billing "/usr/src/$1"
  cd "/usr/src/$1"
}

prepare_source zlib-1.4 zlib-1.4.tar.xz \
  4f11c512053d7bab8d9e9b89bde3575add3e4c50a383b42ef6cb837035fc5a7c \
  https://zlib.net/zlib-1.4.tar.xz
runuser -u billing -- ./configure --prefix=/usr/local/zlib-1.4
runuser -u billing -- make -j2
runuser -u billing -- make check
make install
ln -sfn /usr/local/zlib-1.4 /usr/local/zlib

prepare_source openssl-3.5.9 openssl-3.5.9.tar.gz \
  603f5602e2eef00d77fbd429d34dcd5822bb301757a1bc9cdb24c670f1eb859a \
  https://www.openssl.org/source/openssl-3.5.9.tar.gz
runuser -u billing -- ./Configure linux-x86_64 shared \
  --prefix=/usr/local/openssl-3.5.9 \
  --openssldir=/usr/local/openssl-3.5.9/ssl --libdir=lib \
  -Wl,-rpath,/usr/local/openssl-3.5.9/lib
runuser -u billing -- make -j2
runuser -u billing -- make test
make install_sw install_ssldirs
ln -sfn /usr/local/openssl-3.5.9 /usr/local/openssl

prepare_source nghttp2-1.71.0 nghttp2-1.71.0.tar.xz \
  c0f55121d88650e4b9227aec28cebaf664d2417ca60fe70be0f8d38829f52116 \
  https://github.com/nghttp2/nghttp2/releases/download/v1.71.0/nghttp2-1.71.0.tar.xz
runuser -u billing -- ./configure \
  --prefix=/usr/local/nghttp2-1.71.0 --enable-lib-only
runuser -u billing -- make -j2
runuser -u billing -- make check
make install
ln -sfn /usr/local/nghttp2-1.71.0 /usr/local/nghttp2

prepare_source libidn2-2.3.8 libidn2-2.3.8.tar.gz \
  f557911bf6171621e1f72ff35f5b1825bb35b52ed45325dcdee931e5d3c0787a \
  https://ftp.gnu.org/gnu/libidn/libidn2-2.3.8.tar.gz
runuser -u billing -- env LDFLAGS="-Wl,-rpath,$PHP85_LIBS" \
  ./configure --prefix=/usr/local/libidn2-2.3.8 --with-included-libunistring
runuser -u billing -- make -j2
runuser -u billing -- make check
make install
ln -sfn /usr/local/libidn2-2.3.8 /usr/local/libidn2

prepare_source libpsl-0.23.1 libpsl-0.23.1.tar.gz \
  8fbb03054556498ba9c4cc48fcaa36a4483748c6504a65bdb9ba348f555b0e56 \
  https://github.com/rockdaboot/libpsl/releases/download/0.23.1/libpsl-0.23.1.tar.gz
runuser -u billing -- env PKG_CONFIG_PATH="$PHP85_PC" \
  LDFLAGS="-Wl,-rpath,$PHP85_LIBS" ./configure \
  --prefix=/usr/local/libpsl-0.23.1 --enable-runtime=libidn2
runuser -u billing -- make -j2
runuser -u billing -- make check
make install
ln -sfn /usr/local/libpsl-0.23.1 /usr/local/libpsl

prepare_source libssh2-1.11.1 libssh2-1.11.1.tar.xz \
  9954cb54c4f548198a7cbebad248bdc87dd64bd26185708a294b2b50771e3769 \
  https://libssh2.org/download/libssh2-1.11.1.tar.xz
runuser -u billing -- patch -p1 < /var/www/billing/docs/upgrade/libssh2-1.11.1-security.patch
runuser -u billing -- env PKG_CONFIG_PATH="$PHP85_PC" \
  CPPFLAGS="-I/usr/local/openssl-3.5.9/include -I/usr/local/zlib-1.4/include" \
  LDFLAGS="-L/usr/local/openssl-3.5.9/lib -L/usr/local/zlib-1.4/lib -Wl,-rpath,$PHP85_LIBS" \
  ./configure --prefix=/usr/local/libssh2-1.11.1 --with-crypto=openssl \
  --with-libssl-prefix=/usr/local/openssl-3.5.9 --with-libz --disable-docker-tests
runuser -u billing -- make -j2
runuser -u billing -- make check
make install
ln -sfn /usr/local/libssh2-1.11.1 /usr/local/libssh2

prepare_source curl-8.23.0 curl-8.23.0.tar.xz \
  8dadd7d2536a314f982ad05a651b713f426bf7d02cc2c76cffb9796f2218e6c5 \
  https://curl.se/download/curl-8.23.0.tar.xz
runuser -u billing -- env PKG_CONFIG_PATH="$PHP85_PC" \
  LDFLAGS="-Wl,-rpath,$PHP85_LIBS" ./configure \
  --prefix=/usr/local/curl-8.23.0 \
  --with-openssl=/usr/local/openssl-3.5.9 --with-zlib=/usr/local/zlib-1.4 \
  --with-nghttp2=/usr/local/nghttp2-1.71.0 --with-libidn2=/usr/local/libidn2-2.3.8 \
  --with-libpsl=/usr/local/libpsl-0.23.1 --with-libssh2=/usr/local/libssh2-1.11.1 \
  --with-gssapi=/usr --enable-ldap --enable-ldaps --enable-threaded-resolver \
  --with-ca-bundle=/etc/pki/tls/certs/ca-bundle.crt
runuser -u billing -- make -j2
make install
ln -sfn /usr/local/curl-8.23.0 /usr/local/curl
/usr/local/curl/bin/curl --version
/usr/local/curl/bin/curl --fail --silent --show-error --http2 \
  --output /dev/null --write-out 'HTTP=%{http_code} version=%{http_version} TLS=%{ssl_verify_result}\n' \
  https://www.php.net/

prepare_source libxml2-2.15.4 libxml2-2.15.4.tar.xz \
  98087fd181d9070724f3fbc65c7377db03038eb92bd882374daff44940138821 \
  https://download.gnome.org/sources/libxml2/2.15/libxml2-2.15.4.tar.xz
runuser -u billing -- env LDFLAGS="-Wl,-rpath,$PHP85_LIBS" \
  ./configure --prefix=/usr/local/libxml2-2.15.4 --with-zlib=/usr/local/zlib-1.4
runuser -u billing -- make -j2
runuser -u billing -- make check
make install
ln -sfn /usr/local/libxml2-2.15.4 /usr/local/libxml2

prepare_source libxslt-1.1.45 libxslt-1.1.45.tar.xz \
  9acfe68419c4d06a45c550321b3212762d92f41465062ca4ea19e632ee5d216e \
  https://download.gnome.org/sources/libxslt/1.1/libxslt-1.1.45.tar.xz
runuser -u billing -- env LDFLAGS="-Wl,-rpath,$PHP85_LIBS" \
  ./configure --prefix=/usr/local/libxslt-1.1.45 \
  --with-libxml-prefix=/usr/local/libxml2-2.15.4 --without-python --with-crypto
runuser -u billing -- make -j2
runuser -u billing -- make check
make install
ln -sfn /usr/local/libxslt-1.1.45 /usr/local/libxslt
```

Expect curl 8.23.0, OpenSSL 3.5.9, zlib 1.4, HTTP2, IDN, PSL, SFTP/SCP, LDAP/LDAPS and GSS-API. The HTTPS check should report HTTP 200, version 2 and `TLS=0`. The libraries use their own RPATH entries; the old PHP continues using its own libraries.

## 2. Build PHP 8.5.12, SOAP and GeoIP

SOAP is built into PHP. GeoIP 1.4.0 uses a pinned `rlerdorf/geoip` commit and is loaded directly from `php.ini`; retain `/usr/share/GeoIP/GeoIP.dat` from the working installation.

```bash
prepare_source php-8.5.12 php-8.5.12.tar.xz \
  08bc2eba2a588654ade1357174aa646b761556c862dda0678345ee29ed481209 \
  https://www.php.net/distributions/php-8.5.12.tar.xz
PHP85_CURL_FEATURES=$(/usr/local/curl/bin/curl-config --features | tr '\n' ' ')
runuser -u billing -- env \
  PKG_CONFIG_PATH="$PHP85_PC" LDFLAGS="-Wl,-rpath,$PHP85_LIBS" \
  JPEG_CFLAGS=-I/usr/include JPEG_LIBS=-ljpeg \
  CURL_CFLAGS=-I/usr/local/curl-8.23.0/include \
  CURL_LIBS='-L/usr/local/curl-8.23.0/lib -lcurl' \
  CURL_FEATURES="$PHP85_CURL_FEATURES" \
  php_cv_have_avx512=no php_cv_have_avx512vbmi=no \
  ax_cv_have_func_attribute_ifunc=no ./configure \
    --prefix=/usr/local/php-8.5.12 \
    --with-config-file-path=/usr/local/php-8.5.12/etc \
    --disable-all --enable-cli --enable-cgi --disable-phpdbg \
    --with-openssl --with-curl --with-zlib --with-bz2 \
    --with-mysqli --enable-pdo --with-pdo-mysql=mysqlnd \
    --without-sqlite3 --without-pdo-sqlite \
    --with-mysql-sock=/var/lib/mysql/mysql.sock \
    --enable-session --enable-filter --enable-ctype --enable-tokenizer \
    --enable-bcmath --enable-calendar --enable-mbstring \
    --enable-gd --with-jpeg --with-freetype --with-gettext --with-iconv \
    --with-libxml --enable-dom --enable-simplexml --enable-xml \
    --enable-xmlreader --enable-xmlwriter --with-xsl --with-tidy \
    --enable-soap --enable-pcntl --enable-posix --enable-sockets \
    --enable-ftp --enable-exif --enable-fileinfo --enable-phar --with-zip \
    --enable-shmop --enable-sysvmsg --enable-sysvsem --enable-sysvshm --with-readline
runuser -u billing -- make -j2
make install

prepare_source geoip-1.4.0 geoip-1.4.0.tar.gz \
  26504132b1834e62c269739aa52d28436563b01611aaa3d00bd31f4d21a731d3 \
  https://codeload.github.com/rlerdorf/geoip/tar.gz/090fa2f215c55e6a2b6116065facf7e2602bcf34
runuser -u billing -- /usr/local/php-8.5.12/bin/phpize
runuser -u billing -- ./configure \
  --with-php-config=/usr/local/php-8.5.12/bin/php-config \
  --with-geoip=/usr --with-libdir=lib64
runuser -u billing -- make -j2
make install

install -d -m 0755 /usr/local/php-8.5.12/etc
install -m 0644 /usr/src/php-8.5.12/php.ini-production \
  /usr/local/php-8.5.12/etc/php.ini
printf '\nextension=geoip.so\n' >> /usr/local/php-8.5.12/etc/php.ini
```

The new `/usr/local/php-8.5.12/etc/php.ini` starts with the supplied `php.ini-production`. Transfer required local settings, paths and limits from the active php.ini. For this example, set:

```ini
date.timezone = Europe/Berlin
short_open_tag = Off
memory_limit = 128M
max_input_vars = 1000
post_max_size = 32M
upload_max_filesize = 64M
register_argc_argv = Off
report_memleaks = On
session.serialize_handler = php
session.gc_maxlifetime = 43200
mysqli.default_socket = /var/lib/mysql/mysql.sock
pdo_mysql.default_socket = /var/lib/mysql/mysql.sock
sendmail_path = /usr/sbin/sendmail -t -i
curl.cainfo = /etc/pki/tls/certs/ca-bundle.crt
openssl.cafile = /etc/pki/tls/certs/ca-bundle.crt
```

Use the socket from the existing MySQL installation and match the application connection settings. Match the timezone, mail transport and limits to your deployment. Retain other settings from the new template; do not copy old extensions. Do not transfer obsolete `session.sid_length`, `session.sid_bits_per_character`, `disable_classes`, `log_errors_max_len` or `mysqli.reconnect`.

```bash
runuser -u billing -- /usr/local/php-8.5.12/bin/php -v
runuser -u asterisk -- /usr/local/php-8.5.12/bin/php -v
/usr/local/php-8.5.12/bin/php-cgi -v
/usr/local/php-8.5.12/bin/php --ini
/usr/local/php-8.5.12/bin/php -d error_reporting=-1 -m
ldd /usr/local/php-8.5.12/bin/php
runuser -u asterisk -- test -r /usr/share/GeoIP/GeoIP.dat
```

CLI and CGI must report 8.5.12 without startup warnings. Check `mysqli`, `pdo_mysql`, `curl`, `openssl`, `mbstring`, `gd`, `soap`, `geoip`, `pcntl`, `posix`, `sockets`, XML/XSL, `zip` and Zend OPcache. In `ldd`, OpenSSL, curl, zlib, libxml2 and libxslt must use the prepared `/usr/local/<package>-<version>` paths; there must be no `not found` entries.

## 3. Update application code from GitHub

The Git checkout must be clean and `origin` must point to the project repository. Check both before stopping services:

```bash
runuser -u billing -- git -C /var/www/billing status --short
runuser -u billing -- git -C /var/www/billing remote -v
```

In a maintenance window, suspend new web operations and calls, then wait for active calls, callbacks and existing cron jobs to finish. Zero channels do not replace checking background jobs. Stop PHP consumers next. The `is-active` output must contain three `inactive` lines.

```bash
/usr/local/asterisk/sbin/asterisk -C /etc/asterisk/asterisk.conf \
  -rx 'core show channels count'
systemctl stop httpd crond a2b-callback-daemon-php.service
if systemctl is-active httpd crond a2b-callback-daemon-php.service; then
  exit 1
fi

runuser -u billing -- git -C /var/www/billing checkout master
runuser -u billing -- git -C /var/www/billing pull --ff-only origin master
```

If `pull` fails, stop and resolve local changes; do not use `reset --hard`. No intermediate PHP 7.x installation is required.

### Runtime directory for the Rate Card API

If the API is enabled, set `A2B_WEB_USER` to the account under which PHP executes `webservice/display_ratecard.php`. For suPHP, check the account for the API virtual host (`billing` in this example). Add the line printed below to `/etc/tmpfiles.d/a2billing.conf` once, alongside the shared `/run/a2billing` rule.

```bash
A2B_WEB_USER=billing
A2B_RATECARD_DIR=/run/a2billing-ratecard-$(id -u "$A2B_WEB_USER")
printf 'd %s 0700 %s - -\n' "$A2B_RATECARD_DIR" "$A2B_WEB_USER"
```

After saving the rule, create the directory before starting Apache. Verify that `stat` shows the PHP account and mode `700`. At boot, systemd-tmpfiles recreates the directory with the same owner and permissions.

```bash
systemd-tmpfiles --create /etc/tmpfiles.d/a2billing.conf
stat -c '%U %a %n' "$A2B_RATECARD_DIR"
```

On systems with SELinux enabled, add the following file context rule if it is missing, then apply it to the directory and its contents.

```bash
semanage fcontext -a -t httpd_var_run_t '/(var/)?run/a2billing-ratecard-[0-9]+(/.*)?'
restorecon -R "$A2B_RATECARD_DIR"
```

## 4. Update Composer and packages

Use the new PHP explicitly while the shared link still selects the old version. Download the current stable Composer 2 through the official installer and verify SHA384. Run `update` to resolve the updated `composer.json`, updating local `vendor` and `composer.lock`, including transitive dependencies. The lock file is generated locally; neither supplying one from another server nor deleting the existing file is required.

Packages are resolved from current `master`'s `composer.json` for the actual PHP 8.5 process. After updating, link phpSysInfo to the project configuration:

```bash
cd /usr/src
/usr/local/curl/bin/curl --fail --location --output composer-setup.php \
  https://getcomposer.org/installer
PHP85_COMPOSER_SHA=$(/usr/local/curl/bin/curl --fail --silent --show-error \
  https://composer.github.io/installer.sig)
printf '%s  %s\n' "$PHP85_COMPOSER_SHA" /usr/src/composer-setup.php | sha384sum -c -
runuser -u billing -- /usr/local/php-8.5.12/bin/php /usr/src/composer-setup.php \
  --2 --install-dir=/var/www/billing/common/lib --filename=composer.phar
rm /usr/src/composer-setup.php

cd /var/www/billing
runuser -u billing -- /usr/local/php-8.5.12/bin/php common/lib/composer.phar --version
runuser -u billing -- /usr/local/php-8.5.12/bin/php common/lib/composer.phar \
  --working-dir=common/lib update --no-dev --prefer-dist --no-interaction
runuser -u billing -- /usr/local/php-8.5.12/bin/php common/lib/composer.phar \
  --working-dir=common/lib check-platform-reqs --no-dev

PHP85_SYSINFO=/var/www/billing/common/lib/vendor/phpsysinfo/phpsysinfo/phpsysinfo.ini
if [ ! -e "$PHP85_SYSINFO" ] && [ ! -L "$PHP85_SYSINFO" ]; then
  runuser -u billing -- ln -s ../../../phpsysinfo.ini "$PHP85_SYSINFO"
fi
test "$(readlink -f "$PHP85_SYSINFO")" = /var/www/billing/common/lib/phpsysinfo.ini
```

If the final `test` fails, inspect the existing `phpsysinfo.ini`: retain its local settings in `common/lib/phpsysinfo.ini` and link the package to that file. Do not automatically overwrite an unknown configuration.

Composer automatically prefers the dependency set with Google Speech-to-Text and Cloud Storage. With current Composer security checks enabled, if no compatible secure SDK dependency set is available, it installs the core application without the SDKs. Selection follows dependency compatibility and security advisories, with no fixed PHP version exclusions; do not bypass security or platform checks. Without the SDKs, conversation transcription and emailed transcripts (`SEND TEXT`) are unavailable, and recognition attempts produce an explanation in the email and callback log. Audio attachments (`SEND SOUND`) and Google Text-to-Speech greetings do not require these SDKs.

The following library checks send no email, call no Google API and do not change the database.

```bash
cd /var/www/billing
runuser -u billing -- /usr/local/php-8.5.12/bin/php -d error_reporting=-1 <<'PHP'
<?php
set_error_handler(function ($level, $message, $file, $line) {
    if ($level & error_reporting()) throw new ErrorException($message, 0, $level, $file, $line);
    return false;
});
require '/var/www/billing/common/lib/vendor/autoload.php';
foreach (array('Smarty\\Smarty', 'GuzzleHttp\\Client', 'PHPMailer\\PHPMailer\\PHPMailer',
    'mitoteam\\jpgraph\\MtJpGraph') as $class) {
    if (!class_exists($class)) throw new RuntimeException($class);
}
if (class_exists('Google\\Cloud\\Speech\\V1p1beta1\\SpeechClient') || class_exists('Google\\Cloud\\Storage\\StorageClient')) {
    foreach (array('Google\\Cloud\\Speech\\V1p1beta1\\SpeechClient', 'Google\\Cloud\\Storage\\StorageClient',
        'Google\\Auth\\Credentials\\ServiceAccountCredentials') as $class) {
        if (!class_exists($class)) throw new RuntimeException($class);
    }
    $key = str_repeat('php85-check-', 4);
    $jwt = Firebase\JWT\JWT::encode(array('sub' => 'check'), $key, 'HS256');
    $claims = Firebase\JWT\JWT::decode($jwt, new Firebase\JWT\Key($key, 'HS256'));
    if ($claims->sub !== 'check') throw new RuntimeException('JWT');
    $timestamp = new Google\Protobuf\Timestamp();
    $timestamp->setSeconds(123);
    $copy = new Google\Protobuf\Timestamp();
    $copy->mergeFromString($timestamp->serializeToString());
    if ((int)$copy->getSeconds() !== 123) throw new RuntimeException('Protobuf');
} else {
    echo "Google Speech-to-Text unavailable: SDK dependencies are not installed\n";
}
$countries = new League\ISO3166\ISO3166();
if ($countries->alpha2('UA')['alpha3'] !== 'UKR') throw new RuntimeException('ISO3166');
if (!(ADONewConnection('mysqli') instanceof ADODB_mysqli)) throw new RuntimeException('ADOdb');
echo "PHP ", PHP_VERSION, ": dependencies OK\n";
PHP
```

Expect `dependencies OK` without PHP warnings. Package versions follow `composer.json` constraints; successful dependency resolution does not replace application acceptance after startup.

## 5. Update the existing database

Before updating, run the SQL checks below against your database and record customer count, total credit and CDR count. The example database is `a2billing` on `127.0.0.1`; substitute the actual values. The password is requested interactively.

```bash
PATH=/usr/local/mysql/bin:/usr/bin:/bin mysql \
  --host=127.0.0.1 --user=root --password a2billing <<'SQL'
SHOW INDEX FROM cc_receipt_item WHERE Key_name='idx_cc_receipt_item_id_receipt';
SELECT config_key FROM cc_config WHERE config_key IN ('cache_enabled','cache_path');
SELECT COUNT(*) AS cards, SUM(credit) AS credit FROM cc_card;
SELECT COUNT(*) AS cdr FROM cc_call;
SQL
```

After pulling the code, run the standard updater from its own directory. It prompts for the database name, host and MySQL administrator credentials:

```bash
cd /var/www/billing/DataBase/mysql-5.x
install -m 0600 /dev/null /var/log/a2billing-schema-update.log
PATH=/usr/local/mysql/bin:/usr/bin:/bin bash ./UPDATE-a2billing-nixonch.sh \
  2>&1 | tee /var/log/a2billing-schema-update.log
grep -n '^ERROR' /var/log/a2billing-schema-update.log || true
```

The log has mode 0600 and contains the entered connection parameters because the script prints its MySQL command. The script uses `mysql -f` and always exits with code 0. Review every SQL error in the log. Repeated `ADD COLUMN`/`ADD INDEX` operations may report existing objects; verify their structure individually. Resolve access, connection, SQL syntax and missing-table errors before starting services. Neither the last message nor exit code 0 proves a successful migration.

Repeat the SQL checks above. Expect index `idx_cc_receipt_item_id_receipt` on `id_receipt` and no SQLite configuration rows. Compare customer count, total credit and CDR count with their initial values; investigate unexplained changes. CDR are written directly to MySQL. Remove any remaining `Cronjobs/a2billing_batch_cache.php` invocation from the active crontab.

`DataBase/mysql-8.x/a2billing-install.sql` is for a new, empty database. Do not apply it to the existing database. This procedure does not upgrade the MySQL server.

## 6. Switch PHP and start services

The suPHP handler must use `/usr/bin/php-cgi`. AGI and callback use `#!/usr/bin/php -q`; `/var/lib/asterisk/agi-bin` links must point to the current project `AGI`. DocumentRoot paths are `/var/www/billing/admin` and `/var/www/billing/customer`. Retain callback permissions and set `WorkingDirectory=/var/www/billing/CallBack` and `ExecStart=/var/www/billing/CallBack/callback-daemon-php/callback_daemon.php`. Run `systemctl daemon-reload` if editing a unit file.

`Cronjobs/crontab.billing.example` is exclusively for user `billing`; its installed location is `/var/spool/cron/billing`. Review it with `crontab -u billing -l` and edit it with `crontab -u billing -e`. Entries have five schedule fields followed by the command, without a username.

Also review existing PHP jobs in the `asterisk` user's crontab with `crontab -u asterisk -l`; edit them with `crontab -u asterisk -e`. PHP jobs for both users must use `/usr/bin/php` through the shared link instead of a version-specific old path. Preserve existing scheduling. Confirm `/usr/local/php` is a symlink and `/usr/local/php.next` is unused, then:

```bash
ln -s /usr/local/php-8.5.12 /usr/local/php.next
mv -Tf /usr/local/php.next /usr/local/php
ln -sfn /usr/local/php/bin/php /usr/bin/php
ln -sfn /usr/local/php/bin/php-cgi /usr/bin/php-cgi
hash -r
/usr/bin/php -v
/usr/bin/php-cgi -v
/usr/bin/php --ini
httpd -t
systemctl start httpd a2b-callback-daemon-php.service crond
systemctl is-active httpd mysqld asterisk a2b-callback-daemon-php.service crond
systemctl is-enabled httpd mysqld asterisk a2b-callback-daemon-php.service crond || true
PHP85_CALLBACK_PID=$(systemctl show -p MainPID a2b-callback-daemon-php.service | cut -d= -f2)
readlink -f "/proc/$PHP85_CALLBACK_PID/exe"
```

The daemon executable must be `/usr/local/php-8.5.12/bin/php`. Services must be active and enabled; enable a disabled service with `systemctl enable <name>`. For DHCP with Apache bound to a particular IP, enable `systemctl enable NetworkManager-wait-online.service`.

In a browser, check PHP 8.5.12, administrator/customer login, graphs, phpSysInfo, DIDX/SOAP, receipt totals/sorting/pagination and payment confirmation. Make an answered ordinary call and callback; verify connection, CDR and charges. Review fresh Apache, Asterisk and callback logs (`journalctl -u a2b-callback-daemon-php.service --since '10 minutes ago'`). Acceptance requires no new Fatal/Warning/Deprecated messages, beyond simply starting services. Restore operations and normal job scheduling after acceptance.
