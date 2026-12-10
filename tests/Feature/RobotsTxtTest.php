<?php

namespace Tests\Feature;

use Tests\TestCase;

class RobotsTxtTest extends TestCase
{
    private const PRODUCTION = 'https://shop.fulltechapp.com';

    /**
     * @return list<string>
     */
    private function lines(): array
    {
        return array_map('trim', file(public_path('robots.txt'), FILE_IGNORE_NEW_LINES) ?: []);
    }

    public function test_robots_tro_toi_sitemap_tren_ten_mien_that(): void
    {
        $this->assertContains('Sitemap: '.self::PRODUCTION.'/sitemap.xml', $this->lines());
        $this->assertSame([], array_values(array_filter($this->lines(), fn (string $line) => str_contains($line, 'localhost'))));
    }

    public function test_robots_chan_url_co_tham_so_loc(): void
    {
        $lines = $this->lines();

        $this->assertContains('User-agent: *', $lines);
        $this->assertContains('Disallow: /*?', $lines);
        $this->assertNotContains('Disallow: /', $lines);
    }
}
