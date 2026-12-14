#!/usr/bin/env bash
# Forward port 8080 to 80 inside the dev container.
#
# WordPress' site URL is http://localhost:8080 (see config/domain.php). That
# port is only published on the host; inside the container the web server
# listens on 80. Browsers running in the container (e.g. the Pest e2e tests in
# tests/e2e) follow WordPress' redirects to :8080, so forward it here.
set -eu

if (exec 3<>/dev/tcp/127.0.0.1/8080) 2>/dev/null; then
    exit 0
fi

if ! command -v socat >/dev/null 2>&1; then
    sudo apt-get update -qq && sudo apt-get install -y -qq socat
fi

nohup socat TCP-LISTEN:8080,fork,reuseaddr TCP:127.0.0.1:80 >/dev/null 2>&1 &
echo "Forwarding localhost:8080 -> localhost:80"
