<?php

namespace Tests\Feature;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * Runs scripts/deploy.sh the way the deploy job does, against a throwaway
 * repository standing in for the server's checkout. Only the paths that stop
 * before the site goes down are exercised: the rest needs a real server.
 */
class DeployScriptTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir().'/deploy-script-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->root.'/work');

        $this->git('init --quiet --bare --initial-branch=main origin.git', $this->root);
        $this->git('init --quiet --initial-branch=main', $this->root.'/work');
        $this->git('remote add origin ../origin.git');
        $this->commit('first');
        $this->git('clone --quiet origin.git server', $this->root);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);

        parent::tearDown();
    }

    public function test_commit_khong_nam_tren_main_bi_tu_choi(): void
    {
        $this->git('checkout --quiet -b stray');
        $stray = $this->commit('stray', push: false);

        $result = $this->deploy($stray);

        $this->assertSame(1, $result->exitCode());
        $this->assertStringContainsString('Refusing to deploy', $result->errorOutput());
        $this->assertSame($this->serverHead(), $this->git('rev-parse origin/main'));
    }

    public function test_commit_cu_hon_dau_main_duoc_bo_qua_va_khong_keo_lui_server(): void
    {
        $older = $this->commit('second');
        $newest = $this->commit('third');
        $this->git('pull --quiet --ff-only', $this->root.'/server');

        $result = $this->deploy($older);

        $this->assertSame(0, $result->exitCode());
        $this->assertStringContainsString('Skipping '.$older, $result->output());
        $this->assertSame($newest, $this->serverHead());
    }

    public function test_dau_main_qua_kiem_tra_commit_va_dung_o_buoc_kiem_tra_env(): void
    {
        $newest = $this->commit('second');

        // The stand-in checkout has no .env, so the run stops at that guard,
        // which comes after the commit checks and before the site goes down.
        $result = $this->deploy($newest);

        $this->assertSame(1, $result->exitCode());
        $this->assertStringNotContainsString('Skipping', $result->output());
        $this->assertStringContainsString('cannot read', $result->errorOutput());
    }

    private function deploy(string $sha): ProcessResult
    {
        return Process::path($this->root)
            ->env(['APP_DIR' => $this->root.'/server'])
            ->input((string) file_get_contents(base_path('scripts/deploy.sh')))
            ->run(['bash', '-s', '--', $sha]);
    }

    private function commit(string $message, bool $push = true): string
    {
        $this->git('-c user.name=Test -c user.email=test@example.test commit --quiet --allow-empty -m '.$message);
        $sha = $this->git('rev-parse HEAD');

        if ($push) {
            $this->git('push --quiet origin HEAD:main');
        }

        return $sha;
    }

    private function serverHead(): string
    {
        return $this->git('rev-parse HEAD', $this->root.'/server');
    }

    private function git(string $arguments, ?string $path = null): string
    {
        return trim(Process::path($path ?? $this->root.'/work')->run('git '.$arguments)->throw()->output());
    }
}
