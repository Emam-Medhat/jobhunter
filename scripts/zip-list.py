#!/usr/bin/env python3
"""Builds the file list for the upload zip: no tests, no dev packages, no .env, no local storage, no backups.

Usage: python3 scripts/zip-list.py && zip -q -X /downloads/globaljobhunter-upload.zip -@ < /tmp/ziplist.txt
(Not used by the shipped zip, which is built from a staging copy with composer install --no-dev.)"""
import os, json
lock = json.load(open('composer.lock'))
dev = {p['name'] for p in lock.get('packages-dev', [])}
skip_dirs = {'.git', 'node_modules', 'tests', 'backups', '.phpunit.cache'}
skip_prefix = ('storage/app', 'storage/logs', 'storage/framework/cache',
               'storage/framework/sessions', 'storage/framework/testing')
out = []
for root, dirs, files in os.walk('.'):
    rel = root[2:]
    dirs[:] = [d for d in dirs if d not in skip_dirs]
    if rel.startswith(skip_prefix):
        dirs[:] = []
        continue
    if rel.startswith('vendor'):
        parts = rel.split('/')
        if len(parts) >= 3 and '/'.join(parts[1:3]) in dev:
            dirs[:] = []
            continue
    for f in files:
        p = os.path.join(rel, f) if rel else f
        if p == '.env' or p.endswith('.log') or p == '.phpunit.result.cache':
            continue
        if p.startswith('storage/framework/views/') and p.endswith('.php'):
            continue
        if p.startswith('bootstrap/cache/') and p.endswith('.php'):
            continue
        out.append(p)
open('/tmp/ziplist.txt', 'w').write('\n'.join(sorted(out)) + '\n')
print(len(out), 'files listed')
