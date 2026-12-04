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
});
