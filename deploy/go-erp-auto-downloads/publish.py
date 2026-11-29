#!/usr/bin/python3 -I
"""Puts each new GO ERP Desktop release on the dashboard's «تحميل التطبيق» page by itself.

Runs from go-erp-auto-downloads.timer. It finds the newest published desktop-v* release on GitHub. When that release
is newer than the page's current version, it downloads the installer, checks its size and the sha512 in the
release's latest.yml, stores it as installers/<sha256>.exe, and makes it «current» (the old current becomes
«previous»). Installers no longer listed are removed. Nothing changes when the page is already up to date.
"""
import base64, fcntl, grp, hashlib, json, os, re, sys, tempfile, urllib.request

REPO = 'omarmakramelbaz-hub/F-Backend'
ROOT = '/var/lib/go-erp-manual-updates/shared'
LIST = ROOT + '/downloads.json'
INSTALLERS = ROOT + '/installers'
MAX_BYTES = 1073741824


def log(message):
    print('[go-erp-auto-downloads] ' + message, flush=True)


def fetch(url, accept='application/vnd.github+json'):
    request = urllib.request.Request(url, headers={'Accept': accept, 'User-Agent': 'go-erp-auto-downloads'})
    return urllib.request.urlopen(request, timeout=60)


def version(text):
    match = re.fullmatch(r'(\d+)\.(\d+)\.(\d+)', text or '')
    return tuple(int(part) for part in match.groups()) if match else None


def newest_release():
    with fetch('https://api.github.com/repos/%s/releases?per_page=20' % REPO) as response:
        releases = json.load(response)
    best = None
    for release in releases:
        tag = release.get('tag_name') or ''
        if release.get('draft') or release.get('prerelease') or not tag.startswith('desktop-v'):
            continue
        number = version(tag[len('desktop-v'):])
        if number is None:
            continue
        assets = {asset['name']: asset for asset in release.get('assets', [])}
        installer = assets.get('GO-ERP-Desktop-Setup-%d.%d.%d.exe' % number)
        if installer is None or 'latest.yml' not in assets:
            continue
        if best is None or number > best[0]:
            best = (number, release, installer, assets['latest.yml'])
    return best


def source_revision(release):
    target = release.get('target_commitish') or ''
    if re.fullmatch(r'[0-9a-f]{40}', target):
        return target
    with fetch('https://api.github.com/repos/%s/commits/%s' % (REPO, release['tag_name'])) as response:
        sha = json.load(response).get('sha') or ''
    if not re.fullmatch(r'[0-9a-f]{40}', sha):
        raise SystemExit('no source revision for ' + release['tag_name'])
    return sha


def expected_sha512(latest_yml_url):
    with fetch(latest_yml_url, 'application/octet-stream') as response:
        text = response.read(65536).decode('utf-8')
    match = re.search(r'^sha512:\s*(\S+)\s*$', text, re.M) or re.search(r'sha512:\s*(\S+)', text)
    if not match:
        raise SystemExit('latest.yml has no sha512')
    return base64.b64decode(match.group(1))


def main():
    found = newest_release()
    if found is None:
        log('no published desktop release found')
        return
    number, release, installer, latest_yml = found
    with open(ROOT + '/.downloads.lock', 'a') as lock:
        fcntl.flock(lock, fcntl.LOCK_EX)
        with open(LIST) as handle:
            listed = json.load(handle)
        current = listed.get('current') or {}
        if version(current.get('version')) is not None and number <= version(current['version']):
            return  # already on the page
        text = '%d.%d.%d' % number
        if installer['size'] <= 0 or installer['size'] > MAX_BYTES:
            raise SystemExit('installer size out of range')
        want512 = expected_sha512(latest_yml['browser_download_url'])
        sha256, sha512, size = hashlib.sha256(), hashlib.sha512(), 0
        handle, temporary = tempfile.mkstemp(prefix='.incoming-', dir=INSTALLERS)
        try:
            with os.fdopen(handle, 'wb') as out, fetch(installer['browser_download_url'], 'application/octet-stream') as response:
                while True:
                    chunk = response.read(1048576)
                    if not chunk:
                        break
                    size += len(chunk)
                    if size > MAX_BYTES:
                        raise SystemExit('installer too large')
                    sha256.update(chunk); sha512.update(chunk); out.write(chunk)
            if size != installer['size'] or sha512.digest() != want512:
                raise SystemExit('downloaded installer does not match the release (size or sha512)')
            digest = sha256.hexdigest()
            group = grp.getgrnam('fasakha').gr_gid
            os.chown(temporary, 0, group); os.chmod(temporary, 0o640)
            os.replace(temporary, '%s/%s.exe' % (INSTALLERS, digest))
        except BaseException:
            if os.path.exists(temporary):
                os.unlink(temporary)
            raise
        framework = (current.get('source') or {}).get('framework') or '8.83.29'
        fresh = {'version': text, 'sequence': int(current.get('sequence') or 0) + 1,
                 'source_revision': source_revision(release),
                 'source': {'format': 1, 'files': 1, 'sha256': digest, 'framework': framework},
                 'installer': {'sha256': digest, 'bytes': size, 'path': '/api/desktop-dashboard/update/installer/' + digest},
                 'gui': {}}
        listed['format'] = 1; listed['kind'] = 'go-erp-published-downloads'
        listed['previous'] = current or None; listed['current'] = fresh
        staged = LIST + '.tmp'
        with open(staged, 'w') as out:
            out.write(json.dumps(listed, indent=2) + '\n')
        os.chown(staged, 0, group); os.chmod(staged, 0o640)
        os.replace(staged, LIST)
        keep = {(listed.get(slot) or {}).get('installer', {}).get('sha256') for slot in ('current', 'previous')}
        for name in os.listdir(INSTALLERS):
            if name.endswith('.exe') and name[:-4] not in keep:
                os.unlink(os.path.join(INSTALLERS, name))
        log('published %s (sequence %d)' % (text, fresh['sequence']))


if __name__ == '__main__':
    try:
        main()
    except SystemExit:
        raise
    except Exception as error:  # network hiccups: the timer tries again
        log('failed: %s' % error)
        sys.exit(1)
