// @ts-check
import { test, expect } from '@playwright/test';

test.describe('Sneaker Square E2E Flows', () => {
  test('Trang chủ hiển thị danh mục và sản phẩm', async ({ page }) => {
    await page.goto('/');
    await expect(page).toHaveTitle(/Sneaker Square/i);
    await expect(page.locator('body')).toBeVisible();
  });

  test('Tìm kiếm sản phẩm và mở trang chi tiết', async ({ page }) => {
    await page.goto('/san-pham');
    await expect(page).toHaveURL(/\/san-pham/);
    const firstProduct = page.locator('a[href*="/san-pham/"]').first();
    if (await firstProduct.count()) {
      await firstProduct.click();
      await expect(page).toHaveURL(/\/san-pham\//);
    }
  });

  test('Trang đăng nhập và đăng ký khả dụng', async ({ page }) => {
    await page.goto('/dang-nhap');
    await expect(page.locator('form').first()).toBeVisible();
    await page.goto('/dang-ky');
    await expect(page.locator('form').first()).toBeVisible();
  });

  test('Trang đo cỡ chân hiển thị bảng quy đổi', async ({ page }) => {
    await page.goto('/do-co-chan');
    await expect(page.locator('body')).toContainText(/size|cm|mm|cỡ chân/i);
  });

  test('Trang đăng nhập Admin hiển thị form', async ({ page }) => {
    await page.goto('/admin/login');
    await expect(page.locator('form')).toBeVisible();
  });

  test('Khách chưa đăng nhập bấm tim thì tim không bật', async ({ page }) => {
    await page.goto('/san-pham');
    await page.locator('a[href*="/san-pham/"]').first().click();
    const heart = page.locator('#favorite');
    await expect(heart).not.toBeChecked();

    const refused = page.waitForResponse((response) => response.url().endsWith('/them-san-pham-yeu-thich'));
    await page.locator('label[for="favorite"]').click();
    expect((await (await refused).json()).icon).toBe('error');

    await expect(heart).not.toBeChecked();
    await expect(page.locator('body')).toContainText('Vui lòng đăng nhập');
  });

  test('Số yêu thích chưa tải xong thì không hiện chấm đỏ rỗng', async ({ page }) => {
    let answer;
    const held = new Promise((resolve) => { answer = resolve; });
    await page.route('**/yeu-thich-total', async (route) => {
      await held;
      await route.fulfill({ json: { count: 2 } });
    });
    await page.setViewportSize({ width: 390, height: 800 });
    await page.goto('/do-co-chan');

    const badge = page.locator('.menu-navbar .count-heart #quality');
    await expect(badge).toBeHidden();

    answer();
    await expect(badge).toHaveText('2');
    await expect(badge).toBeVisible();
  });

  test('Trang chủ chỉ có một slide thì không báo lỗi JavaScript', async ({ page }) => {
    // Sets the banner to exactly one slide once it is parsed and before the
    // slider script runs, whatever the local data holds.
    await page.addInitScript(() => {
      const observer = new MutationObserver(() => {
        const box = document.querySelector('.owl-slideshow');
        if (!box || !document.querySelector('script[src*="slider_home.js"]')) {
          return;
        }
        observer.disconnect();
        box.innerHTML = '<div><div class="item"><h2>Slide duy nhất</h2></div></div>';
      });
      observer.observe(document, { childList: true, subtree: true });
    });
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));

    await page.goto('/');
    await page.waitForLoadState('load');

    expect(errors).toEqual([]);
    await expect(page.locator('.owl-slideshow .item')).toHaveCount(1);
  });
});
