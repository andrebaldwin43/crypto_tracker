#!/usr/bin/env bash
set -euo pipefail

if [[ $# -ne 1 || ! "$1" =~ ^[0-9a-f]{40}$ ]]; then
    echo "Expected a tested commit SHA." >&2
    exit 1
fi
expected_commit="$1"

cd ~/crypto_tracker

if [[ "$(git branch --show-current)" != "master" ]]; then
    echo "Switch to master before deploying." >&2
    exit 1
fi

git fetch origin master

if [[ "$(git rev-parse origin/master)" != "$expected_commit" ]]; then
    echo "The tested commit is no longer the latest origin/master; refusing deployment." >&2
    exit 1
fi

if ! git merge-base --is-ancestor HEAD "$expected_commit"; then
    echo "Local master cannot be fast-forwarded to the tested commit." >&2
    exit 1
fi

if [[ -n "$(git diff --name-only HEAD "$expected_commit" -- \
    symfony/composer.json symfony/composer.lock \
    docker/php docker/compose.ec2.yaml docker/nginx/ec2.conf)" ]]; then
    echo "PHP dependencies or Docker configuration changed; deploy those manually." >&2
    exit 1
fi

git merge --ff-only "$expected_commit"

docker run --rm \
    --user "$(id -u):$(id -g)" \
    -e npm_config_cache=/tmp/npm-cache \
    -v "$PWD/symfony:/app" \
    -w /app \
    node:24 sh -c 'npm ci && npm run build'

docker compose -f docker/compose.ec2.yaml exec -T --user www-data php \
    php bin/console cache:clear --env=prod --no-debug

docker compose -f docker/compose.ec2.yaml restart php

echo "Deployment complete. Check the website."
