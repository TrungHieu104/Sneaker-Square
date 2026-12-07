<?php

namespace App\Services\Assistant;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Which browser a guest's chats belong to. It exists only once the guest asks
 * the assistant something, to hand that chat back to them, so it does not wait
 * on the consent to tracking that the visitor id needs.
 */
final class GuestChatId
{
    public const COOKIE = 'ss_chat';

    private const ATTRIBUTE = 'guest_chat_id';

    private const MINUTES = 60 * 24 * 30;

    private const LENGTH = 40;

    private const BOT = '/bot|crawl|spider|slurp/i';

    public function current(): ?string
    {
        $issued = $this->request()->attributes->get(self::ATTRIBUTE);

        if (is_string($issued)) {
            return $issued;
        }

        $id = $this->request()->cookie(self::COOKIE);

        return is_string($id) && preg_match('/^[A-Za-z0-9]{'.self::LENGTH.'}$/', $id) ? $id : null;
    }

    /**
     * @return string|null null for a crawler, which gets no chat
     */
    public function issue(): ?string
    {
        if (preg_match(self::BOT, (string) $this->request()->userAgent())) {
            return null;
        }

        $id = $this->current();

        if ($id === null) {
            $id = Str::random(self::LENGTH);
            Cookie::queue(self::COOKIE, $id, self::MINUTES);
            $this->request()->attributes->set(self::ATTRIBUTE, $id);
        }

        return $id;
    }

    /**
     * Read at the moment of use: a service built for one request must not
     * answer for the next.
     */
    private function request(): Request
    {
        return request();
    }
}
