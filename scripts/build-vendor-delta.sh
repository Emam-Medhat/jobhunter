#!/usr/bin/env bash
# Builds the vendor delta for a host that has no shell, and refuses to produce one that cannot boot.
#
# Usage: bash scripts/build-vendor-delta.sh <output.zip> <package> [package...]
#   e.g. bash scripts/build-vendor-delta.sh /downloads/oauth1-vendor.zip laravel/socialite
#
# Why this exists: an autoload map generated from a development install points at packages that a
# --no-dev install never has (phpunit, pest, mockery, myclabs/deep-copy ...). autoload_files.php runs
# on every single request, so one such path in the shipped map fatals the whole site. The maps here
# always come from a --no-dev install, and the script then proves that every path the shipped maps
# reference exists in a vendor built that way, plus the packages this zip adds.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
out="${1:?output zip path}"
shift
pkgs=("$@")
[ "${#pkgs[@]}" -gt 0 ] || { echo "no packages given" >&2; exit 2; }

stage="$(mktemp -d)"
host="$(mktemp -d)"
trap 'rm -rf "$stage" "$host"' EXIT

cd "$root"
cp composer.json composer.lock "$stage"/
(cd "$stage" && php "$HOME/bin/composer.phar" install --no-dev --no-scripts --no-interaction --ignore-platform-reqs >/dev/null)

python3 - "$stage" "$out" "${pkgs[@]}" <<'PY'
import os, sys, zipfile
stage, out, pkgs = sys.argv[1], sys.argv[2], sys.argv[3:]
vendor = os.path.join(stage, 'vendor')
files = []
for pkg in pkgs:
    top = os.path.join(vendor, pkg)
    if not os.path.isdir(top):
        sys.exit(f'package not installed by a --no-dev install: {pkg}')
    for dirpath, _, names in os.walk(top):
        for n in names:
            files.append(os.path.join(dirpath, n))
meta = [os.path.join(vendor, 'composer', n) for n in sorted(os.listdir(os.path.join(vendor, 'composer')))
        if n.startswith(('autoload_', 'installed.'))]
# vendor/autoload.php names the ComposerAutoloaderInit class. Without it in the archive the host keeps
# its old file, which names the previous hash, and every request dies on class-not-found.
meta.append(os.path.join(vendor, 'autoload.php'))
with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED) as z:
    for f in files + meta:
        z.write(f, os.path.relpath(f, stage))
print(f'{out} {os.path.getsize(out)} bytes {len(files) + len(meta)} entries')
PY

# Prove it: a --no-dev vendor, the delta extracted over it, then every referenced path must exist
# and the autoloader must actually resolve the packages this delta carries.
cp -r "$stage/vendor" "$host/vendor"
python3 - "$out" "$host" <<'PY'
import os, re, sys, zipfile
out, host = sys.argv[1], sys.argv[2]
with zipfile.ZipFile(out) as z:
    z.extractall(host)
vendor = os.path.join(host, 'vendor')
maps = os.path.join(vendor, 'composer')
refs = set()
for name in ['autoload_files.php', 'autoload_static.php', 'autoload_psr4.php', 'autoload_classmap.php', 'autoload_namespaces.php']:
    text = open(os.path.join(maps, name), encoding='utf-8', errors='ignore').read()
    for m in re.findall(r"vendor/([A-Za-z0-9_.\-]+/[A-Za-z0-9_.\-]+)", text):
        refs.add(m)
    for m in re.findall(r"\$vendorDir \. '/([A-Za-z0-9_.\-]+/[A-Za-z0-9_.\-]+)", text):
        refs.add(m)
missing = sorted(r for r in refs if not os.path.exists(os.path.join(vendor, r)))
if missing:
    sys.exit('autoload maps reference paths that are not there: ' + ', '.join(missing))
print(f'every one of {len(refs)} referenced paths exists')

# vendor/autoload.php must name the same ComposerAutoloaderInit hash as autoload_real.php, or the
# host keeps a stale bootstrap that cannot find the class the new autoload_real declares.
import re
real = open(os.path.join(maps, 'autoload_real.php'), encoding='utf-8', errors='ignore').read()
declared = set(re.findall(r'class\s+(ComposerAutoloaderInit[0-9a-f]+)', real))
bootstrap = open(os.path.join(vendor, 'autoload.php'), encoding='utf-8', errors='ignore').read()
named = set(re.findall(r'(ComposerAutoloaderInit[0-9a-f]+)::getLoader', bootstrap))
if not declared or not named:
    sys.exit(f'cannot read the autoloader class name (real={sorted(declared)} bootstrap={sorted(named)})')
if declared != named:
    sys.exit(f'autoload.php names {sorted(named)} but autoload_real.php declares {sorted(declared)}')
print(f'autoload.php names the same class as autoload_real.php ({sorted(declared)[0]})')
PY

php -r 'require $argv[1]; foreach (["Laravel\\Socialite\\SocialiteServiceProvider", "Laravel\\Socialite\\Two\\LinkedInOpenIdProvider", "Firebase\\JWT\\JWT", "GuzzleHttp\\Client"] as $c) { if (! class_exists($c)) { fwrite(STDERR, "missing class: $c\n"); exit(1); } } echo "autoloader resolves the new packages\n";' "$host/vendor/autoload.php"
