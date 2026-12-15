<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

beforeEach(function (): void {
    $this->scanDir = sys_get_temp_dir().'/audit-scan-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->scanDir.'/state');
    File::ensureDirectoryExists($this->scanDir.'/site');
});

afterEach(function (): void {
    File::deleteDirectory($this->scanDir);
});

/**
 * @param  array<int, array{exe: string, path: string, ses: string, auid?: string, proctitle?: string}>  $reads
 * @param  array<int, string>  $cronSessions
 * @param  array<string, string>  $sshSessions  address, then the accepted key, how many seconds before the session it was accepted, and who wrote the line when root did not
 * @param  array<int, string>  $trustedKeyLines
 * @return array<int, array{at: int, exe: string, auid: string, path: string, command: string, origin: string}>
 */
function runAuditScan(string $dir, array $reads, array $cronSessions, array $sshSessions = [], array $trustedKeyLines = []): array
{
    $stamp = gmdate('m/d/Y H:i:s', time() - 60);
    $records = collect($reads)->map(fn (array $read, int $serial): string => implode("\n", [
        '----',
        "type=PROCTITLE msg=audit({$stamp}.100:{$serial}) : proctitle=".($read['proctitle'] ?? basename($read['exe'])),
        "type=PATH msg=audit({$stamp}.100:{$serial}) : item=0 name={$read['path']} nametype=NORMAL",
        "type=CWD msg=audit({$stamp}.100:{$serial}) : cwd=/home/forge",
        "type=SYSCALL msg=audit({$stamp}.100:{$serial}) : arch=x86_64 syscall=openat success=yes auid=".($read['auid'] ?? 'forge')." ses={$read['ses']} exe={$read['exe']} key=relaticle-secrets",
    ]))->implode("\n");

    File::put("{$dir}/records", $records."\n");
    File::put("{$dir}/cron-sessions", implode("\n", $cronSessions)."\n");
    File::put("{$dir}/trusted-ssh-keys", implode("\n", $trustedKeyLines)."\n");
    File::put("{$dir}/ssh-sessions", collect($sshSessions)->map(fn (string $login, string $ses): string => "{$ses} {$login}")->implode("\n")."\n");
    File::put("{$dir}/ausearch", <<<'SH'
        #!/bin/bash
        dir="$(dirname "$0")"
        session=""
        while [[ $# -gt 0 ]]; do
            [[ "$1" == "--session" ]] && session="$2"
            shift
        done
        if [[ -n "$session" ]]; then
            grep -qx "$session" "$dir/cron-sessions" && echo "type=USER_START msg=audit(01/01/2026 00:00:00.000:1) : pid=1 uid=root auid=forge ses=$session exe=/usr/sbin/cron"
            addr="$(awk -v s="$session" '$1 == s { print $2 }' "$dir/ssh-sessions")"
            [[ -n "$addr" ]] && echo "type=USER_START msg=audit(01/01/2026 00:00:00.000:2) : pid=2 uid=root auid=forge ses=$session subj=unconfined msg='op=PAM:session_open grantors=pam_unix acct=forge exe=/usr/sbin/sshd hostname=$addr addr=$addr terminal=ssh res=success'" | sed "s/: pid=2 /: pid=$((1000 + session)) /"
            exit 0
        fi
        cat "$dir/records"
        SH);
    chmod("{$dir}/ausearch", 0755);
    File::put("{$dir}/journalctl", <<<'SH'
        #!/bin/bash
        dir="$(dirname "$0")"
        pid=""
        root_only=""
        for arg in "$@"; do
            [[ "$arg" == _PID=* ]] && pid="${arg#_PID=}"
            [[ "$arg" == _UID=0 ]] && root_only=1
        done
        session_start=1767225600
        awk -v s="$((pid - 1000))" '$1 == s && $3 != "" { print $2, $3, ($4 == "" ? 2 : $4), ($5 == "" ? "root" : $5) }' "$dir/ssh-sessions" | while read -r addr key before writer; do
            [[ "$writer" != root && -n "$root_only" ]] && continue
            echo "$((session_start - before)).100000 Relaticle sshd[$pid]: Accepted publickey for forge from $addr port 50022 ssh2: ED25519 $key"
            echo "$((session_start - before)).200000 Relaticle sshd[$pid]: pam_unix(sshd:session): session opened for user forge(uid=1000) by forge(uid=0)"
        done
        SH);
    chmod("{$dir}/journalctl", 0755);

    Process::env([
        'AUSEARCH' => "{$dir}/ausearch",
        'JOURNALCTL' => "{$dir}/journalctl",
        'STATE_DIR' => "{$dir}/state",
        'SITE_DIR' => "{$dir}/site",
        'TRUSTED_SSH_KEYS' => "{$dir}/trusted-ssh-keys",
        'TZ' => 'UTC',
    ])->run(['bash', base_path('packages/Cloud/ops/auditd/relaticle-audit-scan.sh')])->throw();

    return json_decode(File::get("{$dir}/state/status.json"), true)['unexpected'];
}

it('expects the nightly backup job to list and upload the backups directory', function (): void {
    $unexpected = runAuditScan($this->scanDir, [
        ['exe' => '/usr/bin/find', 'path' => '/home/forge/backups', 'ses' => '41'],
        ['exe' => '/usr/bin/sftp', 'path' => '/home/forge/backups/relaticle_pg_20261120_030001.dump', 'ses' => '41'],
    ], cronSessions: ['41']);

    expect($unexpected)->toBe([]);
});

it('reports an sftp read of a backup from a login session', function (): void {
    $unexpected = runAuditScan($this->scanDir, [
        ['exe' => '/usr/bin/sftp', 'path' => '/home/forge/backups/relaticle_pg_20261120_030001.dump', 'ses' => '77'],
    ], cronSessions: ['41']);

    expect($unexpected)->toHaveCount(1)
        ->and($unexpected[0]['exe'])->toBe('/usr/bin/sftp');
});

it('reports a cron sftp read outside the backups directory', function (): void {
    $unexpected = runAuditScan($this->scanDir, [
        ['exe' => '/usr/bin/sftp', 'path' => '/home/forge/relaticle.com/.env', 'ses' => '41'],
        ['exe' => '/usr/bin/sftp', 'path' => '/home/forge/backups-copy/relaticle.dump', 'ses' => '41'],
    ], cronSessions: ['41']);

    expect(array_column($unexpected, 'path'))->toBe([
        '/home/forge/relaticle.com/.env',
        '/home/forge/backups-copy/relaticle.dump',
    ]);
});

it('names the artisan command and the ssh login behind a read, without its arguments', function (): void {
    $unexpected = runAuditScan($this->scanDir, [
        ['exe' => '/usr/bin/php8.5', 'path' => '/home/forge/relaticle.com/bootstrap/cache/config.php', 'ses' => '77', 'proctitle' => 'php8.5 -d memory_limit=1G artisan tinker --execute echo-secret-code'],
        ['exe' => '/usr/bin/cat', 'path' => '/home/forge/relaticle.com/.env', 'ses' => '41'],
        ['exe' => '/usr/bin/php8.5', 'path' => '/home/forge/relaticle.com/.env', 'ses' => '88', 'proctitle' => 'php8.5 artisan config:show'],
    ], cronSessions: ['41'], sshSessions: ['77' => '203.0.113.9']);

    expect(collect($unexpected)->map(fn (array $read): array => [$read['command'], $read['origin']])->all())->toBe([
        ['artisan tinker', 'ssh from 203.0.113.9'],
        ['cat', 'cron'],
        ['artisan config:show', 'login session 88'],
    ])
        ->and(File::get("{$this->scanDir}/state/status.json"))->not->toContain('echo-secret-code');
});

it('still reports other programs reading a backup from a cron session', function (): void {
    $unexpected = runAuditScan($this->scanDir, [
        ['exe' => '/usr/bin/cat', 'path' => '/home/forge/backups/relaticle_pg_20261120_030001.dump', 'ses' => '41'],
    ], cronSessions: ['41']);

    expect($unexpected)->toHaveCount(1);
});

it('expects every read from an ssh login with a trusted key, from any address', function (): void {
    $unexpected = runAuditScan($this->scanDir, [
        ['exe' => '/usr/bin/php8.5', 'path' => '/home/forge/relaticle.com/bootstrap/cache/config.php', 'ses' => '77', 'proctitle' => 'php8.5 artisan tinker --execute x'],
        ['exe' => '/usr/bin/cat', 'path' => '/home/forge/relaticle.com/storage/oauth-private.key', 'ses' => '79'],
        ['exe' => '/usr/bin/php8.5', 'path' => '/home/forge/relaticle.com/.env', 'ses' => '78', 'proctitle' => 'php8.5 artisan tinker --execute x'],
        ['exe' => '/usr/bin/cat', 'path' => '/home/forge/relaticle.com/.env', 'ses' => '80'],
        ['exe' => '/usr/bin/cat', 'path' => '/home/forge/relaticle.com/storage/oauth-private.key', 'ses' => '81'],
        ['exe' => '/usr/bin/cat', 'path' => '/home/forge/.config/relaticle/secret-reader.json', 'ses' => '41'],
    ], cronSessions: ['41'], sshSessions: [
        '77' => '198.51.100.7 SHA256:ownerKey',
        '79' => '203.0.113.50 SHA256:ownerKey',
        '78' => '198.51.100.7 SHA256:ownerKeyToo',
        '80' => '203.0.113.60 SHA256:ownerKey 259200',
        '81' => '203.0.113.70 SHA256:ownerKey 2 forge',
    ], trustedKeyLines: [
        '# the owner\'s laptop',
        'SHA256:ownerKey  # agents run here',
        '',
    ]);

    expect(collect($unexpected)->map(fn (array $read): array => [$read['command'], $read['origin']])->all())->toBe([
        ['artisan tinker', 'ssh from 198.51.100.7'],
        ['cat', 'ssh from 203.0.113.60'],
        ['cat', 'ssh from 203.0.113.70'],
        ['cat', 'cron'],
    ]);
});

it('expects the boot load of the audit rules and reports auditctl from a login', function (): void {
    $unexpected = runAuditScan($this->scanDir, [
        ['exe' => '/usr/sbin/auditctl', 'path' => '/home/forge/backups', 'ses' => 'unset', 'auid' => 'unset'],
        ['exe' => '/usr/sbin/auditctl', 'path' => '/home/forge/relaticle.com/.env', 'ses' => '77', 'auid' => 'root'],
    ], cronSessions: [], sshSessions: ['77' => '203.0.113.9']);

    expect(collect($unexpected)->map(fn (array $read): array => [$read['command'], $read['origin']])->all())->toBe([
        ['auditctl', 'ssh from 203.0.113.9'],
    ]);
});
