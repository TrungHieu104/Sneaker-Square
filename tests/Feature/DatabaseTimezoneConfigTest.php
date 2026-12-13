<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * `.env.example` ships `DB_TIMEZONE=` blank, and a fresh install copies it as is.
 */
class DatabaseTimezoneConfigTest extends TestCase
{
    private const KEY = 'DB_TIMEZONE';

    protected function tearDown(): void
    {
        unset($_SERVER[self::KEY], $_ENV[self::KEY]);
        putenv(self::KEY);

        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private function mysqlWith(?string $value): array
    {
        if ($value === null) {
            unset($_SERVER[self::KEY], $_ENV[self::KEY]);
            putenv(self::KEY);
        } else {
            $_SERVER[self::KEY] = $_ENV[self::KEY] = $value;
            putenv(self::KEY.'='.$value);
        }

        return (require config_path('database.php'))['connections']['mysql'];
    }

    public function test_mui_gio_de_trong_thi_khong_dat_mui_gio_phien_mysql(): void
    {
        $this->assertNull($this->mysqlWith('')['timezone']);
    }

    public function test_khong_khai_bao_mui_gio_thi_khong_dat_mui_gio_phien_mysql(): void
    {
        $this->assertNull($this->mysqlWith(null)['timezone']);
    }

    public function test_khai_bao_mui_gio_thi_phien_mysql_dung_mui_gio_do(): void
    {
        $this->assertSame('+07:00', $this->mysqlWith('+07:00')['timezone']);
    }
}
