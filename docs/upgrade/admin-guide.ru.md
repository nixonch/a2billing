# Переход A2Billing с PHP 5.6/7.x на PHP 8.5

Инструкция для администратора. Исходное окружение примера: PHP 5.6/7.x и MySQL 5.5.x. Результат: PHP 8.5.12 для Apache/suPHP, AGI, cron и callback, актуальный `master`, обновлённые Composer-пакеты и схема A2Billing. Сервер MySQL остаётся на версии 5.5.x; его обновление выполняется отдельно.

Все команды используют пример `/var/www/billing/`, владельца проекта `billing` и пользователя Asterisk `asterisk`. Заменить их своими значениями. Команды выполнять по порядку в одном Bash-сеансе root; сборка запускается через `runuser` без root-прав. Доступ к GitHub, официальным сайтам исходников и RPM-репозиториям своего выпуска Fedora должен работать.

Ориентировочная область применения — устаревшая Fedora 23–29 x86_64 с systemd, Apache 2.4 + suPHP, GCC 5.3+ с C11 и glibc 2.22+. Это диапазон предпосылок, а не утверждение о проверке каждого выпуска. Для EOL-выпуска нужны архивные репозитории Fedora: https://archives.fedoraproject.org/pub/archive/fedora/linux/. Имена devel-пакетов могут различаться; libzip 1.3.1 и 1.7.0 не подходят. Требования PHP: https://www.php.net/manual/en/install.unix.source.php.

PHP устанавливается параллельно существующему PHP в свободный `/usr/local/php-8.5.12`. Исходники каждого пакета — отдельный `/usr/src/<пакет>-<версия>/`, установка библиотек — `/usr/local/<пакет>-<версия>`. Существующие версии сохраняются, дополнительные backup-копии не создаются. Системные библиотеки остаются под управлением RPM; глобальный `LD_LIBRARY_PATH` и подмена библиотек в `/usr/lib64` не нужны.

Проект должен уже работать на Apache/suPHP и Asterisk. Переключение ниже рассчитано на управляемые администратором ссылки `/usr/bin/php` и `/usr/bin/php-cgi`; если эти пути принадлежат RPM, сначала перевести обработчик на ручную установку средствами пакетного менеджера. Не перезаписывать RPM-файлы ссылками.

## 1. Собрать и установить зависимости

Передать администратору эту инструкцию вместе с лежащим рядом [патчем безопасности libssh2 1.11.1](libssh2-1.11.1-security.patch).

`prepare_source` скачивает архив, проверяет SHA256, распаковывает его в отдельный каталог и передаёт исходники пользователю сборки. Целевые каталоги должны быть свободны. Если пакет уже установлен по этим путям, сначала проверить его версию и привязку библиотек вместо повторной установки поверх него.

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

Ожидаются curl 8.23.0, OpenSSL 3.5.9, zlib 1.4, HTTP2, IDN, PSL, SFTP/SCP, LDAP/LDAPS и GSS-API. HTTPS-проверка должна вывести HTTP 200, версию 2 и `TLS=0`. Новые библиотеки загружаются через собственные RPATH; рабочий старый PHP продолжает использовать свои библиотеки.

## 2. Собрать PHP 8.5.12, SOAP и GeoIP

SOAP встраивается в PHP при сборке. GeoIP 1.4.0 собирается из закреплённого коммита `rlerdorf/geoip` и подключается непосредственно в `php.ini`; база `/usr/share/GeoIP/GeoIP.dat` сохраняется от работающей установки.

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

Основа `/usr/local/php-8.5.12/etc/php.ini` — новый `php.ini-production`. Перенести из действующего php.ini необходимые локальные параметры, пути и лимиты. Для приведённого примера задать:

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

Путь сокета взять из существующей MySQL; он должен совпадать с настройкой подключения приложения. Часовой пояс, почтовый транспорт и лимиты согласовать с текущей установкой. Остальные настройки оставить из нового шаблона; старые расширения не копировать. Не переносить устаревшие `session.sid_length`, `session.sid_bits_per_character`, `disable_classes`, `log_errors_max_len`, `mysqli.reconnect`.

```bash
runuser -u billing -- /usr/local/php-8.5.12/bin/php -v
runuser -u asterisk -- /usr/local/php-8.5.12/bin/php -v
/usr/local/php-8.5.12/bin/php-cgi -v
/usr/local/php-8.5.12/bin/php --ini
/usr/local/php-8.5.12/bin/php -d error_reporting=-1 -m
ldd /usr/local/php-8.5.12/bin/php
runuser -u asterisk -- test -r /usr/share/GeoIP/GeoIP.dat
```

CLI и CGI должны показывать 8.5.12 без стартовых предупреждений. Проверить модули `mysqli`, `pdo_mysql`, `curl`, `openssl`, `mbstring`, `gd`, `soap`, `geoip`, `pcntl`, `posix`, `sockets`, XML/XSL, `zip`, Zend OPcache. В `ldd` OpenSSL, curl, zlib, libxml2 и libxslt должны указывать на подготовленные `/usr/local/<пакет>-<версия>`; строк `not found` быть не должно.

## 3. Обновить код из GitHub

Git-каталог должен быть чистым, а `origin` — указывать на репозиторий проекта. Проверить это до остановки служб:

```bash
runuser -u billing -- git -C /var/www/billing status --short
runuser -u billing -- git -C /var/www/billing remote -v
```

В окно обслуживания закрыть новые веб-операции и звонки, дождаться завершения текущих звонков, callback и уже запущенных cron-задач. Нулевое количество каналов не заменяет проверку фоновых задач. Затем остановить потребителей PHP. Вывод `is-active` должен содержать три `inactive`.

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

При ошибке `pull` остановиться и разобраться с локальными изменениями, не применять `reset --hard`. Версии PHP 7.x как промежуточный этап не устанавливаются.

### Каталог состояния Rate Card API

Если API включён, указать в `A2B_WEB_USER` пользователя, от имени которого PHP выполняет `webservice/display_ratecard.php`. Для suPHP проверить учётную запись виртуального хоста API (в примере — `billing`). Добавить выведенную ниже строку в `/etc/tmpfiles.d/a2billing.conf` один раз, рядом с правилом для общего каталога `/run/a2billing`.

```bash
A2B_WEB_USER=billing
A2B_RATECARD_DIR=/run/a2billing-ratecard-$(id -u "$A2B_WEB_USER")
printf 'd %s 0700 %s - -\n' "$A2B_RATECARD_DIR" "$A2B_WEB_USER"
```

Сохранить правило и создать каталог до запуска Apache. В выводе `stat` проверить владельца (пользователя PHP) и режим `700`. При загрузке системы systemd-tmpfiles создаст каталог с теми же владельцем и правами.

```bash
systemd-tmpfiles --create /etc/tmpfiles.d/a2billing.conf
stat -c '%U %a %n' "$A2B_RATECARD_DIR"
```

При включённом SELinux добавить следующее правило контекста файлов, если оно ещё отсутствует, и применить его к каталогу и его содержимому.

```bash
semanage fcontext -a -t httpd_var_run_t '/(var/)?run/a2billing-ratecard-[0-9]+(/.*)?'
restorecon -R "$A2B_RATECARD_DIR"
```

## 4. Обновить Composer и пакеты

Использовать новый PHP явно, пока общая ссылка ещё выбирает старый. Получить актуальный стабильный Composer 2 официальным установщиком с проверкой SHA384. Затем выполнить `update`: он подбирает пакеты по обновлённому `composer.json`, обновляет локальные `vendor` и `composer.lock`, включая связанные зависимости. Lock-файл формируется локально; передавать его с другого сервера или удалять существующий не требуется.

Пакеты подбираются из `composer.json` свежего `master` под реально запущенный PHP 8.5. После обновления связать phpSysInfo с конфигурацией проекта:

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

Если последний `test` завершается ошибкой, проверить существующий `phpsysinfo.ini`: сохранить его локальные параметры в `common/lib/phpsysinfo.ini` и связать пакет с этим файлом. Не перезаписывать неизвестную конфигурацию автоматически.

Composer автоматически предпочитает набор зависимостей с Google Speech-to-Text и Cloud Storage. Если при включённых проверках безопасности актуального Composer совместимый безопасный набор зависимостей SDK недоступен, основное приложение устанавливается без SDK. Выбор определяется совместимостью зависимостей и сведениями об уязвимостях, без фиксированных исключений по версиям PHP; не обходить проверки безопасности или платформы. Без SDK недоступны распознавание разговоров и отправка расшифровок по почте (`SEND TEXT`); при попытке распознавания пояснение появляется в письме и журнале callback-службы. Аудиовложения (`SEND SOUND`) и генерация приветствий через Google Text-to-Speech не требуют этих SDK.

Проверка библиотек ниже не отправляет почту, не обращается к Google API и не меняет БД.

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

Ожидается `dependencies OK` без PHP-предупреждений. Версии выбираются по ограничениям `composer.json`; успешный подбор не заменяет приёмку приложения после запуска.

## 5. Обновить существующую БД

Перед запуском проверить на своей БД количество клиентов, сумму балансов и количество CDR командами ниже и записать значения. В примере имя БД — `a2billing`, хост — `127.0.0.1`; заменить на действующие. Пароль вводится интерактивно.

```bash
PATH=/usr/local/mysql/bin:/usr/bin:/bin mysql \
  --host=127.0.0.1 --user=root --password a2billing <<'SQL'
SHOW INDEX FROM cc_receipt_item WHERE Key_name='idx_cc_receipt_item_id_receipt';
SELECT config_key FROM cc_config WHERE config_key IN ('cache_enabled','cache_path');
SELECT COUNT(*) AS cards, SUM(credit) AS credit FROM cc_card;
SELECT COUNT(*) AS cdr FROM cc_call;
SQL
```

Из каталога обновления после `pull` запустить штатный скрипт. Он запросит имя БД, хост и учётные данные администратора MySQL:

```bash
cd /var/www/billing/DataBase/mysql-5.x
install -m 0600 /dev/null /var/log/a2billing-schema-update.log
PATH=/usr/local/mysql/bin:/usr/bin:/bin bash ./UPDATE-a2billing-nixonch.sh \
  2>&1 | tee /var/log/a2billing-schema-update.log
grep -n '^ERROR' /var/log/a2billing-schema-update.log || true
```

Журнал имеет права 0600 и содержит введённые параметры подключения: скрипт печатает команду MySQL. Скрипт использует `mysql -f` и всегда завершает работу с кодом 0. Поэтому проверить все SQL-ошибки в журнале. Повторные `ADD COLUMN`/`ADD INDEX` могут сообщать о существующих объектах; для каждого такого случая сверить структуру. Ошибки доступа, подключения, SQL-синтаксиса и отсутствующих таблиц должны быть устранены до запуска служб. Не считать отсутствие последней ошибки или код 0 доказательством успеха.

Повторить SQL-проверки выше. Должен существовать индекс `idx_cc_receipt_item_id_receipt` по `id_receipt`, запрос настроек SQLite должен вернуть пустой результат. Сопоставить количество клиентов, сумму балансов и количество CDR с исходными значениями; необъяснимых изменений быть не должно. CDR записываются напрямую в MySQL. Удалить из действующего crontab вызов `Cronjobs/a2billing_batch_cache.php`, если он там сохранился.

`DataBase/mysql-8.x/a2billing-install.sql` предназначен для новой пустой БД. Его не применять к существующей БД; сервер MySQL по этой инструкции не обновляется.

## 6. Переключить PHP и запустить службы

В suPHP обработчик PHP должен использовать `/usr/bin/php-cgi`. AGI и callback — `#!/usr/bin/php -q`; ссылки `/var/lib/asterisk/agi-bin` должны вести к актуальному `AGI` проекта. DocumentRoot: `/var/www/billing/admin` и `/var/www/billing/customer`. Для callback сохранить действующие права и настроить `WorkingDirectory=/var/www/billing/CallBack`, `ExecStart=/var/www/billing/CallBack/callback-daemon-php/callback_daemon.php`. Если изменён unit-файл, выполнить `systemctl daemon-reload`.

`Cronjobs/crontab.billing.example` предназначен исключительно для пользователя `billing`; установленный файл — `/var/spool/cron/billing`. Просмотреть его командой `crontab -u billing -l`, редактировать — `crontab -u billing -e`. Записи содержат пять полей расписания и команду без имени пользователя.

Также проверить существующие PHP-задачи в crontab пользователя `asterisk` командой `crontab -u asterisk -l`; редактировать их командой `crontab -u asterisk -e`. PHP-задачи обоих пользователей должны использовать `/usr/bin/php` через общую ссылку, а не путь старой версии. Сохранить существующее расписание. Убедиться, что `/usr/local/php` является ссылкой, а `/usr/local/php.next` свободен; затем:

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

Демон должен показывать `/usr/local/php-8.5.12/bin/php`. Службы должны быть активны и включены в автозапуск; для отключённой службы выполнить `systemctl enable <имя>`. При DHCP и Apache с привязкой к конкретному IP включить `systemctl enable NetworkManager-wait-online.service`.

Проверить в браузере PHP 8.5.12, входы администратора и клиента, графики, phpSysInfo, DIDX/SOAP, список квитанций с сортировкой по сумме и страницами, подтверждение веб-оплаты. Выполнить обычный звонок и callback с ответом: проверить соединение, CDR и списание. Просмотреть свежие журналы Apache, Asterisk и callback (`journalctl -u a2b-callback-daemon-php.service --since '10 minutes ago'`). Успешная приёмка требует отсутствия новых Fatal/Warning/Deprecated, а не только успешного запуска служб. После приёмки открыть операции и штатное выполнение задач.

