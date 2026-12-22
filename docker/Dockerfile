# syntax=docker/dockerfile:1.7
# Municipio container image, built from the repository root:
#
#   docker build --secret id=acf_pro_key,env=ACF_PRO_KEY -f docker/Dockerfile -t municipio:local .
#
# PHP_VERSION selects the PHP minor version for both the server layer (lsphp)
# and the builder. 8.3 is the production default; 8.4 and 8.5 are available for
# testing, e.g. `--build-arg PHP_VERSION=8.4`. Each supported version has a
# digest-pinned ols-php<version> alias stage below; any other value fails the
# build. See docker/ols/README.md for adding a version.
#
# Stages:
#   ols      OpenLiteSpeed + lsphp server layer; configuration lives in docker/ols/.
#   node     Node.js binaries for the builder.
#   builder  Builds Municipio with Composer and npm.
#   runtime  The final image: the ols stage plus the built Municipio.

ARG PHP_VERSION=8.3

# --- OpenLiteSpeed server layer (docker/ols/) -------------------------------
# One vendor base per supported PHP version, each pinned by tag and
# multi-architecture digest. BuildKit only pulls the stage PHP_VERSION selects.
FROM litespeedtech/openlitespeed:1.9.4-lsphp83@sha256:628ae67acd413213d28bfa553bd333e1bd2f655aad0919a2f000eb16103dda83 AS ols-php8.3
FROM litespeedtech/openlitespeed:1.9.4-lsphp84@sha256:7a181565c3caa4122fe0a90c6e5de238bb886ec892d4c8c1a33463a11e495263 AS ols-php8.4
FROM litespeedtech/openlitespeed:1.9.4-lsphp85@sha256:bd06211f175cba46573194876c0e47525e692034a5a7dc8d35dbca267f2f9535 AS ols-php8.5

FROM ols-php${PHP_VERSION} AS ols

ARG PHP_VERSION

# The vendor image provides OpenLiteSpeed, lsphp, and the common PHP extensions.
# Add only Municipio-specific packages and PHP configuration.
RUN --mount=type=bind,source=docker/ols/scripts/install-extensions.sh,target=install-extensions.sh <<EOT
  set -eu
  ./install-extensions.sh
EOT

# Vhost template lives in the image (referenced by httpd_config.conf at runtime).
COPY docker/ols/config/vhost.conf $LS_FD/conf/templates/docker.conf
COPY --chmod=755 docker/ols/scripts/entrypoint.sh /entrypoint.sh
COPY --chmod=755 docker/ols/scripts/configure-runtime.sh /usr/local/bin/ols-hbg-configure

# Configure the Municipio listener/vhost and snapshot server config for
# empty-volume hydration.
RUN --mount=type=bind,source=docker/ols/scripts/configure-listener.sh,target=configure-listener.sh <<EOT
  set -eu
  ./configure-listener.sh
  chown -R lsadm:lsadm $LS_FD/conf
  cp -RP $LS_FD/conf/. $LS_FD/.conf/
EOT

EXPOSE 80
ENTRYPOINT ["/entrypoint.sh"]
CMD []

# --- Municipio build ----------------------------------------------------------
# Node.js is copied from the official image instead of installed from
# NodeSource, so it matches the Debian release of the PHP image below.
FROM node:24-bookworm-slim AS node

# The build stage only needs PHP CLI, Composer, Node.js and Git. It uses the
# slim official PHP image rather than the OpenLiteSpeed runtime image.
FROM php:${PHP_VERSION}-cli-bookworm AS builder

# Git lets Composer fetch VCS packages; unzip lets it extract dist archives
# (the PHP image ships neither unzip nor ext-zip).
RUN apt-get update && \
    apt-get install -y --no-install-recommends git unzip && \
    rm -rf /var/lib/apt/lists/*

# WP-CLI (copied into the runtime image, which the startup scripts use)
ADD --chmod=755 https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar /usr/local/bin/wp

# PHP Composer
COPY --from=composer/composer:latest-bin /composer /usr/bin/composer

# Node 24.*
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm && \
    ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx && \
    node --version && npm --version && wp --version --allow-root

# Set the working directory for the application.
WORKDIR /var/www/vhosts/localhost/html

# Build the checked-out source revision. Release workflows check out either
# the release PR head or the pushed semver tag before invoking this Dockerfile.
COPY . .

# Build the project with Composer and the Municipio build script.
# ext-imagick is only needed at runtime (the runtime image provides it), so it
# is not installed here just to satisfy Composer's platform check.
RUN --mount=type=secret,id=acf_pro_key,required=true \
    --mount=type=secret,id=npmrc,target=/root/.npmrc \
    ACF_PRO_KEY="$(cat /run/secrets/acf_pro_key)" && \
    export COMPOSER_AUTH='{"http-basic": {"connect.advancedcustomfields.com": {"username": "'"$ACF_PRO_KEY"'", "password": "http://localhost"}}}' && \
    php composer-local-merge.php install --prefer-dist --no-progress --optimize-autoloader --classmap-authoritative --ignore-platform-req=ext-imagick && \
    php ./build.php --cleanup --no-composer-in-child-packages --install-npm && \
    rm -rf .git config-example docker && \
    chmod -R 755 .

# Translations. Kept in its own layer so changes here do not rebuild the
# Composer/npm layer above. Neither step needs a database or a WP install.
#
# 1. WordPress core language packs from wordpress.org, matching the bundled
#    core version. The packs already contain .l10n.php files.
# 2. PHP translation files (.l10n.php) for bundled plugins, mu-plugins and
#    themes that only ship .po/.mo. WordPress 6.5+ prefers .l10n.php.
ARG WP_LOCALES="sv_SE"
RUN <<EOT
  set -eu
  wp_version="$(php -r 'include "wp/wp-includes/version.php"; echo $wp_version;')"
  translations="$(curl -fsSL "https://api.wordpress.org/translations/core/1.0/?version=${wp_version}")"
  mkdir -p wp-content/languages
  for locale in ${WP_LOCALES}; do
    package="$(printf '%s' "$translations" | php -r '
      $data = json_decode(stream_get_contents(STDIN), true);
      foreach ($data["translations"] ?? [] as $t) {
        if ($t["language"] === $argv[1]) { echo $t["package"]; exit(0); }
      }
      exit(1);' "$locale")" || { echo "No core language pack for ${locale} (WordPress ${wp_version})" >&2; exit 1; }
    echo "Installing core language pack ${locale}: ${package}"
    curl -fsSL -o /tmp/lang.zip "$package"
    unzip -oq /tmp/lang.zip -d wp-content/languages
    rm /tmp/lang.zip
  done

  find wp-content/plugins wp-content/mu-plugins wp-content/themes \
       -name '*.po' -not -path '*/node_modules/*' -not -path '*/vendor/*' \
       -printf '%h\n' | sort -u | \
    xargs -r -n1 wp i18n make-php --allow-root
EOT

# --- Final image ----------------------------------------------------------------
# Start from the ols stage above so build tools and package manager caches do
# not become part of the deployed image.
FROM ols AS runtime

USER root

WORKDIR /var/www/vhosts/localhost/html

# WP-CLI is needed by the startup scripts, but Composer, Node.js, npm, and Git
# are build-only dependencies and stay in the builder stage.
COPY --from=builder /usr/local/bin/wp /usr/local/bin/wp
COPY --from=builder --chown=1000:1000 /var/www/vhosts/localhost/html/ ./

COPY --chown=1000:1000 --chmod=755 docker/wordpress/htaccess ./htaccess
COPY --chown=1000:1000 --chmod=755 docker/wordpress/config ./config
COPY --chown=1000:1000 --chmod=755 docker/wordpress/setup ./setup

RUN mkdir -p wp-content/uploads/cache/blade-cache && \
    chown 1000:1000 wp-content/uploads wp-content/uploads/cache wp-content/uploads/cache/blade-cache

EXPOSE 80

# Define a health check for the web server
HEALTHCHECK CMD test "$(curl -s -o /dev/null -w '%{http_code}' http://localhost/)" = "200"

ENTRYPOINT ["./setup/setup.py"]
