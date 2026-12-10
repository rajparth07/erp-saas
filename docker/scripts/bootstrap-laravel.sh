#!/usr/bin/env sh
# One-time scaffolding of the application from the official Laravel React starter kit
# (Laravel 13, Inertia, React, TypeScript, Tailwind CSS, shadcn/ui, Fortify).
#
# Run from the repository root:
#   docker compose run --rm --no-deps app sh docker/scripts/bootstrap-laravel.sh
#
# Existing files (docs, README, .gitignore, CLAUDE.md, docker/) are never overwritten.
# The starter kit's Packagist release is stale (Laravel 12), so the kit is taken from its
# GitHub repository at a pinned commit, recorded in docs/system-architecture.md.
set -eu

STARTER_KIT_REPO="https://github.com/laravel/react-starter-kit.git"
STARTER_KIT_COMMIT="528c23be248f19a316048a1f8fbe3f74d6c73807"

if [ -f artisan ]; then
    echo "Laravel is already installed (artisan exists). Nothing to do."
    exit 0
fi

TMP_DIR="$(mktemp -d)"
git clone --quiet "$STARTER_KIT_REPO" "$TMP_DIR/app"
git -C "$TMP_DIR/app" checkout --quiet "$STARTER_KIT_COMMIT"
rm -rf "$TMP_DIR/app/.git" "$TMP_DIR/app/.github"

# Copy without overwriting files that already exist in the repository.
cp -Rn "$TMP_DIR/app/." ./
rm -rf "$TMP_DIR"

composer install --no-interaction --prefer-dist
echo "Starter kit scaffolded at ${STARTER_KIT_COMMIT}."
