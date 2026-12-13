// @ts-check
import { test, expect } from '@playwright/test';
import zlib from 'node:zlib';

// A photo of a bare dark floor, built here so the test needs no image file.
function floorPhoto(width, height) {
  const chunk = (type, data) => {
    const body = Buffer.concat([Buffer.from(type), data]);
    const length = Buffer.alloc(4);
    length.writeUInt32BE(data.length);
    const crc = Buffer.alloc(4);
    crc.writeUInt32BE(zlib.crc32(body));
    return Buffer.concat([length, body, crc]);
  };
  const header = Buffer.alloc(13);
  header.writeUInt32BE(width, 0);
  header.writeUInt32BE(height, 4);
  header.writeUInt8(8, 8);
  header.writeUInt8(2, 9);
  const row = Buffer.concat([Buffer.from([0]), Buffer.alloc(width * 3, 40)]);
  return Buffer.concat([
    Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]),
    chunk('IHDR', header),
    chunk('IDAT', zlib.deflateSync(Buffer.concat(Array(height).fill(row)))),
    chunk('IEND', Buffer.alloc(0)),
  ]);
}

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

  // TC-A04-6
  test('Ảnh không có tờ A4 thì báo lý do và không chọn sẵn size', async ({ page }) => {
    await page.goto('/do-co-chan');
    await page.locator('#foot-photo').setInputFiles({ name: 'san-nha.png', mimeType: 'image/png', buffer: floorPhoto(300, 400) });

    await expect(page.locator('#foot-status')).toContainText('Không tìm thấy tờ giấy A4', { timeout: 20000 });
    await expect(page.locator('#foot-status')).toHaveClass(/is-error/);
    await expect(page.locator('#foot-size-input')).toHaveValue('');
  });

  // TC-A06-6: the size it remembers is out in every colour, so it says so
  // instead of ticking a size nobody can buy. Which sizes are out depends on
  // the data, so the page's own stock table is emptied for that size first.
  test('Size đã nhớ hết hàng ở mọi màu thì báo hết và không chọn sẵn', async ({ page }) => {
    let answer;
    const remembered = new Promise((resolve) => { answer = resolve; });
    await page.route('**/co-chan-cua-toi', async (route) => {
      await route.fulfill({ json: await remembered });
    });

    await page.goto('/san-pham');
    const links = await page.locator('a[href*="/san-pham/"]').evaluateAll((as) => [...new Set(as.map((a) => a.href))]);
    let label = null;
    for (const href of links) {
      await page.goto(href);
      if (await page.locator('#foot-suggest').count() && await page.locator('.product-list_size label[data-size]').count()) {
        label = page.locator('.product-list_size label[data-size]').first();
        break;
      }
    }
    expect(label, 'a shoe page with sizes').not.toBeNull();

    const size = await label.getAttribute('data-size');
    await page.evaluate((inputId) => {
      const sizeId = document.getElementById(inputId).value;
      Object.keys(variantStock).filter((key) => key.split('-')[1] === sizeId).forEach((key) => { variantStock[key] = 0; });
    }, await label.getAttribute('for'));
    answer({ size: Number(size), source: 'measured' });

    await expect(page.locator('#foot-suggest')).toContainText(`Size ${size} (size bạn đã đo) đã hết hàng ở mẫu này.`);
    await expect(page.locator("input[name='options-size']:checked")).toHaveCount(0);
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
