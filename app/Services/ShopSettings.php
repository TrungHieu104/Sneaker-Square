<?php

namespace App\Services;

use App\Enums\CustomerSegment;
use App\Models\SettingModel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Values the admin can change without a deploy.
 *
 * Every read goes through the cache because the auto-complete job and every
 * order page ask for the same handful of keys; a write forgets the cached copy
 * so the new value applies on the next read.
 */
class ShopSettings
{
    public const AUTO_COMPLETE_DAYS = 'orders.auto_complete_days';

    public const DEFAULT_AUTO_COMPLETE_DAYS = 7;

    public const MIN_DAYS = 1;

    public const MAX_DAYS = 30;

    public const RETURN_DAYS = 'orders.return_days';

    public const DEFAULT_RETURN_DAYS = 7;

    public const PAYMENT_WINDOW = 'orders.payment_window_minutes';

    public const DEFAULT_PAYMENT_WINDOW = 30;

    /**
     * Below five minutes a customer who is sent to their banking app and back
     * loses the order on the way; above a day, stock sits behind orders
     * nobody is going to pay for.
     */
    public const MIN_PAYMENT_WINDOW = 5;

    public const MAX_PAYMENT_WINDOW = 1440;

    public const ASSISTANT_MODEL = 'assistant.model';

    public const OLLAMA = 'ollama';

    /**
     * The models the support assistant may run on: Claude cheapest first, then
     * the open model on the shop's own Ollama server. Haiku is enough because
     * Laravel looks the facts up and the model only reads and words them; a
     * larger model reads harder questions better.
     *
     * @var array<string, string>
     */
    public const ASSISTANT_MODELS = [
        'claude-haiku-5-5' => 'Claude Haiku 5.5: nhanh, chi phí thấp nhất',
        'claude-sonnet-5-5' => 'Claude Sonnet 5.5: hiểu câu hỏi khó tốt hơn, chi phí khoảng 20 lần Haiku',
        'claude-opus-5-5' => 'Claude Opus 5.5: mạnh nhất, chi phí khoảng 40 lần Haiku',
        self::OLLAMA => 'Ollama: model mã nguồn mở chạy trên máy của shop, miễn phí, chậm và kém chính xác hơn Claude',
    ];

    public const DEFAULT_ASSISTANT_MODEL = 'claude-haiku-5-5';

    public const ASSISTANT_IDLE_HOURS = 'assistant.idle_close_hours';

    // Long enough for a customer to come back to the answer the next day.
    public const DEFAULT_ASSISTANT_IDLE_HOURS = 24;

    /**
     * Under an hour a customer still reading the answer finds the bot back;
     * past a week, a chat staff forgot to close keeps the bot silent as long.
     */
    public const MIN_ASSISTANT_IDLE_HOURS = 1;

    public const MAX_ASSISTANT_IDLE_HOURS = 168;

    /**
     * The abandoned-cart reminder, keyed by the form field that edits each
     * value.
     *
     * @var array<string, string>
     */
    public const CART_REMINDER = [
        'enabled' => 'cart_reminder.enabled',
        'first_hours' => 'cart_reminder.first_hours',
        'second_enabled' => 'cart_reminder.second_enabled',
        'second_hours' => 'cart_reminder.second_hours',
        'max_age_days' => 'cart_reminder.max_age_days',
        'coupon_percent' => 'cart_reminder.coupon_percent',
        'coupon_days' => 'cart_reminder.coupon_days',
        'offer_min_value' => 'cart_reminder.offer_min_value',
        'offer_cooldown_days' => 'cart_reminder.offer_cooldown_days',
    ];

    public const CART_REMINDER_DEFAULTS = [
        'enabled' => 1,
        'first_hours' => 4,
        'second_enabled' => 1,
        'second_hours' => 24,
        'max_age_days' => 7,
        'coupon_percent' => 5,
        'coupon_days' => 3,
        'offer_min_value' => 1_000_000,
        'offer_cooldown_days' => 90,
    ];

    /**
     * Bounds for the numeric values: an hour is the soonest a reminder stops
     * feeling like being watched, a week the longest a second one still
     * refers to a cart the shopper remembers. A cooldown of 0 suggests a
     * coupon to the same customer as often as they qualify.
     *
     * @var array<string, array{int, int}>
     */
    public const CART_REMINDER_LIMITS = [
        'first_hours' => [1, 72],
        'second_hours' => [2, 168],
        'max_age_days' => [1, 30],
        'coupon_percent' => [1, 30],
        'coupon_days' => [1, 30],
        'offer_min_value' => [0, 100_000_000],
        'offer_cooldown_days' => [0, 365],
    ];

    /**
     * What each segment is offered: the coupon percent a campaign or a hand
     * given coupon starts from, the share of an order paid back into the
     * wallet, and the most one order is paid back. A null cap means no ceiling.
     *
     * @var array<string, array{discount: int, cashback: int, cap: ?int}>
     */
    public const SEGMENT_OFFER_DEFAULTS = [
        'loyal' => ['discount' => 5, 'cashback' => 5, 'cap' => 100_000],
        'promising' => ['discount' => 10, 'cashback' => 2, 'cap' => 50_000],
        'regular' => ['discount' => 10, 'cashback' => 0, 'cap' => null],
        'at_risk' => ['discount' => 15, 'cashback' => 0, 'cap' => null],
        'lost' => ['discount' => 10, 'cashback' => 0, 'cap' => null],
    ];

    /**
     * @var array<string, array{int, int}>
     */
    public const SEGMENT_OFFER_LIMITS = [
        'discount' => [1, 30],
        'cashback' => [0, 20],
        'cap' => [1_000, 10_000_000],
    ];

    // Stored for "no ceiling", since an empty setting reads as never set.
    private const NO_CAP = 0;

    private const SEGMENT_CASHBACK_ENABLED = 'segments.cashback_enabled';

    /**
     * @return array{discount: int, cashback: int, cap: ?int}
     */
    public function segmentOffer(CustomerSegment $segment): array
    {
        $defaults = self::SEGMENT_OFFER_DEFAULTS[$segment->value];
        $key = 'segments.'.$segment->value.'.';
        [$minDiscount, $maxDiscount] = self::SEGMENT_OFFER_LIMITS['discount'];
        [$minCashback, $maxCashback] = self::SEGMENT_OFFER_LIMITS['cashback'];
        $cap = (int) $this->get($key.'cap', (string) ($defaults['cap'] ?? self::NO_CAP));

        return [
            'discount' => max($minDiscount, min($maxDiscount, (int) $this->get($key.'discount', (string) $defaults['discount']))),
            'cashback' => max($minCashback, min($maxCashback, (int) $this->get($key.'cashback', (string) $defaults['cashback']))),
            'cap' => $cap > self::NO_CAP ? $cap : null,
        ];
    }

    /**
     * Off until an admin turns it on, since every order it covers costs the
     * shop money. Turning it off leaves the percentages in place for later.
     */
    public function segmentCashbackEnabled(): bool
    {
        return $this->get(self::SEGMENT_CASHBACK_ENABLED, '0') === '1';
    }

    public function setSegmentCashbackEnabled(bool $enabled): void
    {
        $this->put(self::SEGMENT_CASHBACK_ENABLED, $enabled ? '1' : '0');
    }

    /**
     * @param  array<string, array{discount: int, cashback: int, cap: ?int}>  $offers  keyed by segment value
     */
    public function setSegmentOffers(array $offers): void
    {
        foreach ($offers as $segment => $offer) {
            $key = 'segments.'.$segment.'.';
            $this->put($key.'discount', (string) $offer['discount']);
            $this->put($key.'cashback', (string) $offer['cashback']);
            $this->put($key.'cap', (string) ($offer['cap'] ?? self::NO_CAP));
        }
    }

    /**
     * The coupon values are what an admin offering one by hand starts from:
     * the automatic reminders never carry a coupon, or shoppers would learn
     * that leaving a cart is how to get one.
     *
     * @return array{enabled: bool, first_hours: int, second_enabled: bool, second_hours: int, max_age_days: int, coupon_percent: int, coupon_days: int, offer_min_value: int, offer_cooldown_days: int}
     */
    public function cartReminder(): array
    {
        $values = [];

        foreach (self::CART_REMINDER as $field => $key) {
            $value = (int) $this->get($key, (string) self::CART_REMINDER_DEFAULTS[$field]);

            if (isset(self::CART_REMINDER_LIMITS[$field])) {
                [$min, $max] = self::CART_REMINDER_LIMITS[$field];
                $value = max($min, min($max, $value));
            }

            $values[$field] = $value;
        }

        // The second reminder has to come after the first, whatever is stored.
        $values['second_hours'] = max($values['second_hours'], $values['first_hours'] + 1);

        return [
            'enabled' => $values['enabled'] === 1,
            'first_hours' => $values['first_hours'],
            'second_enabled' => $values['second_enabled'] === 1,
            'second_hours' => $values['second_hours'],
            'max_age_days' => $values['max_age_days'],
            'coupon_percent' => $values['coupon_percent'],
            'coupon_days' => $values['coupon_days'],
            'offer_min_value' => $values['offer_min_value'],
            'offer_cooldown_days' => $values['offer_cooldown_days'],
        ];
    }

    /**
     * @param  array<string, int|bool>  $values  keyed as CART_REMINDER is
     */
    public function setCartReminder(array $values): void
    {
        foreach (self::CART_REMINDER as $field => $key) {
            if (array_key_exists($field, $values)) {
                $this->put($key, (string) (int) $values[$field]);
            }
        }
    }

    /**
     * The shop's own details as the storefront prints them, keyed by the
     * form field that edits each one.
     *
     * @var array<string, string>
     */
    public const SHOP_INFO = [
        'address' => 'shop.address',
        'phone' => 'shop.phone',
        'email' => 'shop.email',
        'map_embed' => 'shop.map_embed',
        'fanpage_embed' => 'shop.fanpage_embed',
    ];

    /**
     * Keyed by the provider name the social login routes carry, which is also
     * the checkbox name on the settings form.
     *
     * @var array<string, string>
     */
    public const SOCIAL_LOGIN = [
        'google' => 'social_login.google',
        'facebook' => 'social_login.facebook',
    ];

    /**
     * Days after the carrier reports a parcel delivered before the order is
     * treated as received, for the customer who never presses the button.
     */
    public function autoCompleteDays(): int
    {
        $days = (int) $this->get(self::AUTO_COMPLETE_DAYS, (string) self::DEFAULT_AUTO_COMPLETE_DAYS);

        // A value typed straight into the database is not validated; clamping
        // here keeps a zero from completing every order the moment it arrives.
        return max(self::MIN_DAYS, min(self::MAX_DAYS, $days));
    }

    public function setAutoCompleteDays(int $days): void
    {
        $this->put(self::AUTO_COMPLETE_DAYS, (string) $days);
    }

    /**
     * Days after an order completes during which the customer may still ask
     * to send it back.
     */
    public function returnDays(): int
    {
        $days = (int) $this->get(self::RETURN_DAYS, (string) self::DEFAULT_RETURN_DAYS);

        return max(self::MIN_DAYS, min(self::MAX_DAYS, $days));
    }

    public function setReturnDays(int $days): void
    {
        $this->put(self::RETURN_DAYS, (string) $days);
    }

    /**
     * How long a gateway order holds its stock waiting to be paid.
     */
    public function paymentWindowMinutes(): int
    {
        $minutes = (int) $this->get(self::PAYMENT_WINDOW, (string) self::DEFAULT_PAYMENT_WINDOW);

        return max(self::MIN_PAYMENT_WINDOW, min(self::MAX_PAYMENT_WINDOW, $minutes));
    }

    public function setPaymentWindowMinutes(int $minutes): void
    {
        $this->put(self::PAYMENT_WINDOW, (string) $minutes);
    }

    public function assistantModel(): string
    {
        $model = (string) $this->get(self::ASSISTANT_MODEL, self::DEFAULT_ASSISTANT_MODEL);

        // A model that was taken off the list falls back rather than failing every answer.
        return array_key_exists($model, self::ASSISTANT_MODELS) ? $model : self::DEFAULT_ASSISTANT_MODEL;
    }

    /**
     * The Claude model for whatever still runs on Claude when Ollama answers
     * customers, such as grouping unanswered questions.
     */
    public function claudeModel(): string
    {
        $model = $this->assistantModel();

        return $model === self::OLLAMA ? self::DEFAULT_ASSISTANT_MODEL : $model;
    }

    public function setAssistantModel(string $model): void
    {
        $this->put(self::ASSISTANT_MODEL, $model);
    }

    /**
     * Hours a chat staff answered may sit with no new line before it closes
     * and the bot answers the customer again.
     */
    public function assistantIdleHours(): int
    {
        $hours = (int) $this->get(self::ASSISTANT_IDLE_HOURS, (string) self::DEFAULT_ASSISTANT_IDLE_HOURS);

        return max(self::MIN_ASSISTANT_IDLE_HOURS, min(self::MAX_ASSISTANT_IDLE_HOURS, $hours));
    }

    public function setAssistantIdleHours(int $hours): void
    {
        $this->put(self::ASSISTANT_IDLE_HOURS, (string) $hours);
    }

    /**
     * On until an admin turns one off, since both buttons showed before the
     * switch existed.
     *
     * @return array<string, bool> keyed as SOCIAL_LOGIN is
     */
    public function socialLogin(): array
    {
        return array_map(fn (string $key) => $this->get($key, '1') === '1', self::SOCIAL_LOGIN);
    }

    public function socialLoginEnabled(string $provider): bool
    {
        return $this->socialLogin()[$provider] ?? false;
    }

    /**
     * @param  array<string, bool>  $enabled  keyed as SOCIAL_LOGIN is; a provider left out is turned off
     */
    public function setSocialLogin(array $enabled): void
    {
        foreach (self::SOCIAL_LOGIN as $provider => $key) {
            $this->put($key, ($enabled[$provider] ?? false) ? '1' : '0');
        }
    }

    /**
     * @return array<string, string> keyed as SHOP_INFO is
     */
    public function shopInfo(): array
    {
        $info = [];

        foreach (self::SHOP_INFO as $field => $key) {
            $info[$field] = (string) $this->get($key, '');
        }

        return $info;
    }

    /**
     * The same details for a page or an email to print, with the phone split
     * into groups the way people read a number aloud: 0369 469 525.
     *
     * @return array<string, string> SHOP_INFO's keys plus `phone_display`
     */
    public function shopInfoForDisplay(): array
    {
        $info = $this->shopInfo();
        $digits = $info['phone'];

        $info['phone_display'] = strlen($digits) === 10
            ? substr($digits, 0, 4).' '.substr($digits, 4, 3).' '.substr($digits, 7)
            : $digits;

        return $info;
    }

    /**
     * @param  array<string, ?string>  $info  keyed as SHOP_INFO is
     */
    public function setShopInfo(array $info): void
    {
        foreach (self::SHOP_INFO as $field => $key) {
            if (array_key_exists($field, $info)) {
                $this->put($key, (string) $info[$field]);
            }
        }
    }

    /**
     * The shop's details in the shape the storefront layouts were written
     * for: a list of rows, each with the old contact table's column names.
     * They loop over it, so a missing address prints nothing rather than
     * failing the page.
     *
     * @return Collection<int, object>
     */
    public function storefrontContact(): Collection
    {
        $info = $this->shopInfo();

        return collect([(object) [
            'contact_address' => $info['address'],
            'contact_phone' => $info['phone'],
            'contact_email' => $info['email'],
            'map_link' => $info['map_embed'],
            'fanpage_link' => $info['fanpage_embed'],
        ]]);
    }

    private function get(string $key, ?string $default = null): ?string
    {
        $value = Cache::rememberForever($this->cacheKey($key), function () use ($key) {
            // Cached as an empty string when the row is missing, so a key that
            // was never set does not send every call back to the database.
            return (string) SettingModel::whereKey($key)->value('setting_value');
        });

        return $value === '' ? $default : $value;
    }

    private function put(string $key, string $value): void
    {
        SettingModel::updateOrCreate(['setting_key' => $key], ['setting_value' => $value]);
        Cache::forget($this->cacheKey($key));
    }

    private function cacheKey(string $key): string
    {
        return 'settings.'.$key;
    }
}
