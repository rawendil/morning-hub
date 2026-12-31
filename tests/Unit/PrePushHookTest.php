<?php

use Symfony\Component\Process\Process;

const EMPTY_SHA = '0000000000000000000000000000000000000000';

function prePushHookPath(): string
{
    return dirname(__DIR__, 2).'/.githooks/pre-push';
}

/**
 * Git exports GIT_DIR and friends to hooks, so they are cleared to keep the sandbox isolated
 * from this repository when the suite itself runs from the hook.
 *
 * @param  list<string>  $command
 */
function runInSandbox(string $sandbox, array $command, string $input = ''): Process
{
    $process = new Process($command, $sandbox.'/repo', [
        'PATH' => $sandbox.'/bin:'.getenv('PATH'),
        'GIT_DIR' => false,
        'GIT_WORK_TREE' => false,
        'GIT_INDEX_FILE' => false,
        'GIT_PREFIX' => false,
    ], $input);

    $process->run();

    return $process;
}

function pushedRef(string $sha, string $branch): string
{
    return "refs/heads/{$branch} {$sha} refs/heads/{$branch} ".EMPTY_SHA."\n";
}

beforeEach(function () {
    $this->sandbox = sys_get_temp_dir().'/pre-push-'.bin2hex(random_bytes(6));

    mkdir($this->sandbox.'/bin', recursive: true);
    mkdir($this->sandbox.'/repo');

    $this->fakeComposer = function (int $exitCode): void {
        file_put_contents(
            $this->sandbox.'/bin/composer',
            "#!/bin/sh\necho \"\$@\" >> '{$this->sandbox}/composer.log'\nexit {$exitCode}\n",
        );
        chmod($this->sandbox.'/bin/composer', 0755);
    };

    $this->commit = function (string $content): string {
        file_put_contents($this->sandbox.'/repo/file.txt', $content);
        runInSandbox($this->sandbox, ['git', 'add', 'file.txt']);
        runInSandbox($this->sandbox, [
            'git', '-c', 'user.name=Test', '-c', 'user.email=test@example.test', '-c', 'commit.gpgsign=false',
            'commit', '-q', '-m', 'test',
        ])->isSuccessful() ?: throw new RuntimeException('Could not commit in the sandbox repository.');

        return trim(runInSandbox($this->sandbox, ['git', 'rev-parse', 'HEAD'])->getOutput());
    };

    $this->push = fn (string $refs): Process => runInSandbox($this->sandbox, [prePushHookPath(), 'origin', 'url'], $refs);

    $this->composerCalls = function (): string {
        $log = $this->sandbox.'/composer.log';

        return is_file($log) ? trim((string) file_get_contents($log)) : '';
    };

    runInSandbox($this->sandbox, ['git', 'init', '-q']);
    ($this->fakeComposer)(0);
    $this->head = ($this->commit)('first');
});

afterEach(function () {
    (new Process(['rm', '-rf', $this->sandbox]))->mustRun();
});

test('a push to a deploying branch runs composer ci once', function (string $branch) {
    $process = ($this->push)(pushedRef($this->head, $branch));

    expect($process->getExitCode())->toBe(0)
        ->and(($this->composerCalls)())->toBe('ci');
})->with(['development', 'master']);

test('a failing quality gate blocks the push', function () {
    ($this->fakeComposer)(1);

    expect(($this->push)(pushedRef($this->head, 'master'))->getExitCode())->not->toBe(0);
});

test('pushes that do not deploy skip the quality gate', function (Closure $refs) {
    ($this->fakeComposer)(1);

    $process = ($this->push)($refs($this->head));

    expect($process->getExitCode())->toBe(0)
        ->and(($this->composerCalls)())->toBe('');
})->with([
    'another branch' => [fn (string $head): string => pushedRef($head, 'feature/master')],
    'a deleted branch' => [fn (string $head): string => pushedRef(EMPTY_SHA, 'development')],
    'nothing to push' => [fn (string $head): string => ''],
]);

test('a commit other than the checked out one is blocked, because the gate would not check it', function () {
    ($this->commit)('second');

    expect(($this->push)(pushedRef($this->head, 'master'))->getExitCode())->not->toBe(0)
        ->and(($this->composerCalls)())->toBe('');
});

test('uncommitted changes to tracked files block the push', function () {
    file_put_contents($this->sandbox.'/repo/file.txt', 'changed');

    expect(($this->push)(pushedRef($this->head, 'master'))->getExitCode())->not->toBe(0)
        ->and(($this->composerCalls)())->toBe('');
});

test('untracked files do not block the push', function () {
    file_put_contents($this->sandbox.'/repo/untracked.txt', 'new');

    expect(($this->push)(pushedRef($this->head, 'master'))->getExitCode())->toBe(0);
});
