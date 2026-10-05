#!/usr/bin/env bash
# Run WP-CLI against the local test site: ./wp.sh plugin list
cd "$(dirname "$0")" && MSYS_NO_PATHCONV=1 docker compose run --rm -T cli wp "$@" 2>&1 | grep -v -e '^ Container ' -e '^$'
