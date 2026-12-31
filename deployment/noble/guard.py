"""Read-only checks for retained Noble images. Never import host PHP or MySQL."""
import hashlib
import os
from pathlib import Path
import re
import stat
import sys


def require(ok, reason):
    if not ok:
        raise ValueError(reason)


def inventory():
    digest = hashlib.sha256()
    for name in ('/etc/nginx', '/etc/php/8.3/fpm', '/var/lib/mysql', '/etc/mysql/mariadb.conf.d'):
        require(not os.path.lexists(name), 'Conflicting runtime path ' + name)
    for root in (Path('/etc/php/8.3'), Path('/etc/mysql')):
        def fail(error):
            raise error
        paths = [root]
        for parent, dirs, files in os.walk(root, onerror=fail):
            paths.extend(Path(parent) / f for f in dirs + files)
        for path in sorted(paths):
            info = path.lstat()
            require(info.st_uid == info.st_gid == 0, 'Unexpected owner')
            if path.is_symlink():
                require(str(path) == '/etc/mysql/my.cnf' and
                        path.resolve(strict=True) == Path('/etc/mysql/my.cnf.fallback'), 'Unexpected link')
                data = os.readlink(path).encode()
            else:
                require(not info.st_mode & 0o022, 'Writable residual')
                require(stat.S_ISDIR(info.st_mode) or stat.S_ISREG(info.st_mode), 'Special file')
                data = path.read_bytes() if path.is_file() else b''
            digest.update(f'{path}:{info.st_mode}:{hashlib.sha256(data).hexdigest()}\n'.encode())
    return digest.hexdigest()


def sources(policy):
    entries = re.findall(r'^\s*-?\d+\s+(\S+)\s+(\S+).* Packages$', policy, re.M)
    require(entries, 'Missing package origins')
    for url, pocket in entries:
        require(re.fullmatch(r'https?://(?:my\.archive|archive|security)\.ubuntu\.com/ubuntu/?', url)
                and re.fullmatch(r'noble(?:-updates|-security|-backports)?/\w+', pocket),
                'Unexpected repository')


def transaction(output, plan):
    changes = []
    for line in output.splitlines():
        require(not line.startswith(('Remv ', 'Purg ')), 'Removal')
        if line.startswith('Inst '):
            match = re.fullmatch(r'Inst ([\w.+-]+) \((\S+) Ubuntu:24\.04/noble(?:-security|-updates)?'
                                 r'(?:, Ubuntu:24\.04/noble(?:-security|-updates)?)* \[(?:amd64|all)\]\)', line)
            require(match, 'Upgrade or non-Noble candidate')
            changes.append('='.join(match.groups()))
    require(changes and sorted(changes) == sorted(plan.splitlines()), 'Dependency drift')


if __name__ == '__main__':
    action, = sys.argv[1:]
    if action == 'inventory':
        print(inventory())
    elif action == 'sources':
        sources(sys.stdin.read())
    elif action == 'transaction':
        transaction(sys.stdin.read(), Path(__file__).with_name('runtime.plan').read_text())
    else:
        sys.exit(64)
