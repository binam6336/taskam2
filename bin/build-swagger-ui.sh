#!/bin/sh
# فقط روی ماشین ساخت؛ وابستگی‌های Node برای هاست لازم نیستند.
set -eu
ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
BUILD=$(mktemp -d)
trap 'rm -rf "$BUILD"' EXIT
curl -fsSL https://codeload.github.com/swagger-api/swagger-ui/tar.gz/refs/tags/v5.36.0 -o "$BUILD/source.tgz"
(cd "$BUILD" && echo 'b37bd2e8946014d372f3d1cf5f9b5ead0f64f45121c8de825d58d8996d4834d7  source.tgz' | sha256sum -c -)
mkdir "$BUILD/src"
tar -xzf "$BUILD/source.tgz" -C "$BUILD/src" --strip-components=1
cp "$ROOT/bin/vendor/swagger-ui/package.json" "$ROOT/bin/vendor/swagger-ui/package-lock.json" "$BUILD/src/"
(cd "$BUILD/src" && npm ci --ignore-scripts --no-audit --no-fund && npm run build:bundle && npm audit --omit=dev)
cp "$BUILD/src/dist/swagger-ui-bundle.js" "$BUILD/src/dist/swagger-ui-bundle.js.LICENSE.txt" "$ROOT/public/assets/vendor/swagger-ui/"
node - "$ROOT" <<'JS'
const fs=require('fs'),path=require('path'),crypto=require('crypto'),dir=path.join(process.argv[2],'public/assets/vendor/swagger-ui'),file=path.join(dir,'build-info.json'),info=JSON.parse(fs.readFileSync(file));
info.bundle_sha256=crypto.createHash('sha256').update(fs.readFileSync(path.join(dir,'swagger-ui-bundle.js'))).digest('hex');fs.writeFileSync(file,JSON.stringify(info,null,2)+'\n');
JS
