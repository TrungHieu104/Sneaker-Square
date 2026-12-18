<?php

namespace Tests\Feature;

use App\Models\AssistantMessageModel as Message;
use App\Models\UserModel;
use App\Services\Assistant\AssistantUnavailable;
use App\Services\Assistant\ClaudeClient;
use App\Services\Assistant\OllamaClient;
use App\Services\Assistant\SupportAssistant;
use App\Services\ShopSettings;
use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Spatie\Permission\Models\Permission;
use Tests\Support\AssistantFixtures;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * The open model on the shop's own Ollama server: chosen in the settings, or
 * answering when Claude fails. Both servers are HTTP stand-ins here.
 */
class OllamaAssistantTest extends TestCase
{
    use AssistantFixtures;
    use RefreshDatabase;
    use ShopFixtures;

    private const QUESTION = 'Shop có gói quà không?';

    private const MODEL = 'qwen3:8b';

    private const URL = 'http://ollama.test';

    private const CLAUDE_KEY = 'test-key';

    private const ADMIN_EMAIL = 'model@example.test';

    private const SHOP_INFO = 'Quản trị Thông tin';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedLookupTables();
    }

    private function shopInfoAdmin(): UserModel
    {
        $admin = $this->makeUser(self::ADMIN_EMAIL, 'chonmodel', role: 1);
        $admin->givePermissionTo(Permission::findOrCreate(self::SHOP_INFO, 'web'));

        return $admin;
    }

    /**
     * Claude reached with a key, answering every call with this HTTP status and body.
     */
    private function claudeFails(int $status, string $type, string $message): void
    {
        config(['services.anthropic.key' => self::CLAUDE_KEY]);
        $handler = new MockHandler;
        $handler->append(...array_fill(0, 5, function () use ($status, $type, $message) {
            $this->claudeRequests[] = [];

            return new Response($status, ['Content-Type' => 'application/json'], (string) json_encode(['type' => 'error', 'error' => ['type' => $type, 'message' => $message]]));
        }));
        $this->app->instance(ClaudeClient::class, new ClaudeClient(
            $this->app->make(ShopSettings::class),
            new Guzzle(['handler' => HandlerStack::create($handler)]),
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function lastTrace(): array
    {
        return Message::where('sender', Message::BOT)->latest('id')->firstOrFail()->meta[SupportAssistant::TRACE];
    }

    public function test_chon_ollama_thi_ollama_tra_loi_va_khong_goi_claude(): void
    {
        $this->fakeClaude();
        $this->fakeOllama('Shop có gói quà miễn phí.');
        app(ShopSettings::class)->setAssistantModel(ShopSettings::OLLAMA);

        $reply = $this->lastBot($this->asVisitor()->ask(self::QUESTION)->assertOk());

        $this->assertSame('Shop có gói quà miễn phí.', $reply['body']);
        $this->assertSame(0, $this->chatCalls());
        $this->assertCount(1, $this->ollamaRequests);
        $trace = $this->lastTrace();
        $this->assertSame('ollama/'.self::MODEL, $trace['model']);
        $this->assertSame(20, $trace['input_tokens']);
        $this->assertSame(5, $trace['output_tokens']);
        $this->assertArrayNotHasKey('fallback_from', $trace);
    }

    public function test_ollama_nhan_json_schema_tat_suy_nghi_va_du_ngu_canh(): void
    {
        $this->fakeOllama();
        app(ShopSettings::class)->setAssistantModel(ShopSettings::OLLAMA);

        $this->asVisitor()->ask(self::QUESTION)->assertOk();

        $request = end($this->ollamaRequests);
        $body = $this->lastOllamaBody();
        $this->assertSame(self::URL.'/api/chat', (string) $request->getUri());
        $this->assertSame(self::MODEL, $body['model']);
        $this->assertFalse($body['stream']);
        $this->assertFalse($body['think']);
        $this->assertSame(['reply', 'answered', 'handoff', 'sources', 'topic'], $body['format']['required']);
        $this->assertSame(16384, $body['options']['num_ctx']);
        $this->assertSame(-1, $body['keep_alive']);
        $this->assertSame('system', $body['messages'][0]['role']);
        $this->assertStringContainsString('KIẾN THỨC CỦA SHOP', $body['messages'][0]['content']);
        $this->assertStringContainsString(self::QUESTION, $body['messages'][1]['content']);
        // Ollama on this machine needs no key, so none is sent.
        $this->assertFalse($request->hasHeader('Authorization'));
    }

    public function test_luat_rieng_cho_ollama_khong_gui_cho_claude(): void
    {
        $this->fakeClaude();
        $this->fakeOllama();

        $this->asVisitor()->ask(self::QUESTION)->assertOk();
        $this->assertStringNotContainsString('QUY ĐỊNH BẮT BUỘC', $this->lastPrompt());

        // The same rules when Ollama answers in Claude's place.
        $this->claudeDown();
        $this->asVisitor()->ask('Shop có bán tất không?')->assertOk();
        $system = $this->lastOllamaBody()['messages'][0]['content'];
        $this->assertStringStartsWith('QUY ĐỊNH BẮT BUỘC', $system);
        $this->assertStringContainsString('KIẾN THỨC CỦA SHOP', $system);
        $this->assertSame(600, $this->lastOllamaBody()['options']['num_predict']);
    }

    public function test_ollama_qua_cong_co_khoa_thi_gui_khoa_trong_header(): void
    {
        $this->fakeOllama(key: 'khoa-cong');
        app(ShopSettings::class)->setAssistantModel(ShopSettings::OLLAMA);

        $this->asVisitor()->ask(self::QUESTION)->assertOk();

        $this->assertSame('Bearer khoa-cong', end($this->ollamaRequests)->getHeaderLine('Authorization'));
    }

    public function test_ollama_co_the_di_qua_9router_openai_endpoint(): void
    {
        config([
            'services.ollama.url' => 'https://router.example.test/v1',
            'services.ollama.model' => 'ollama-local/qwen3:8b',
            'services.ollama.key' => 'router-key',
            'services.ollama.api_mode' => '9router',
        ]);
        $answer = ['reply' => 'Qwen trả lời qua router.', 'answered' => true, 'handoff' => false, 'sources' => []];
        $handler = new MockHandler([new Response(200, ['Content-Type' => 'application/json'], (string) json_encode([
            'model' => 'ollama-local/qwen3:8b',
            'choices' => [['message' => ['content' => "<think>reasoning text</think>\n".json_encode($answer)], 'finish_reason' => 'stop']],
            'usage' => ['prompt_tokens' => 123, 'completion_tokens' => 12],
        ]))]);
        $history = [];
        $stack = HandlerStack::create($handler);
        $stack->push(Middleware::history($history));
        $client = new OllamaClient(new Guzzle(['handler' => $stack]));

        $modelAnswer = $client->ask('system prompt', 'user prompt', ['type' => 'object']);

        $request = $history[0]['request'];
        $body = (array) json_decode((string) $request->getBody(), true);
        $this->assertSame('https://router.example.test/v1/chat/completions', (string) $request->getUri());
        $this->assertSame('ollama-local/qwen3:8b', $body['model']);
        $this->assertSame('json_schema', $body['response_format']['type']);
        $this->assertSame('none', $body['reasoning_effort']);
        $this->assertSame('Bearer router-key', $request->getHeaderLine('Authorization'));
        $this->assertSame('Qwen trả lời qua router.', $modelAnswer->data['reply']);
        $this->assertSame(123, $modelAnswer->inputTokens);
        $this->assertSame(12, $modelAnswer->outputTokens);
    }

    public function test_claude_loi_thi_ollama_tra_loi_thay_va_trace_ghi_ly_do(): void
    {
        $this->claudeDown();
        $this->fakeOllama('Shop chưa có dịch vụ gói quà.');

        $reply = $this->lastBot($this->asVisitor()->ask(self::QUESTION)->assertOk());

        $this->assertSame('Shop chưa có dịch vụ gói quà.', $reply['body']);
        $trace = $this->lastTrace();
        $this->assertSame('ollama/'.self::MODEL, $trace['model']);
        $this->assertSame(ClaudeClient::NO_KEY, $trace['fallback_from']);
        $this->assertArrayNotHasKey('error', $trace);
    }

    public function test_claude_tra_loi_duoc_thi_khong_goi_ollama(): void
    {
        $this->fakeClaude('Câu trả lời của Claude.');
        $this->fakeOllama();

        $reply = $this->lastBot($this->asVisitor()->ask(self::QUESTION)->assertOk());

        $this->assertSame('Câu trả lời của Claude.', $reply['body']);
        $this->assertSame([], $this->ollamaRequests);
    }

    public function test_co_ollama_du_phong_thi_claude_qua_tai_chi_thu_mot_lan(): void
    {
        $this->claudeFails(529, 'overloaded_error', 'Overloaded');
        $this->fakeOllama('Ollama trả lời thay.');

        $reply = $this->lastBot($this->asVisitor()->ask(self::QUESTION)->assertOk());

        $this->assertSame('Ollama trả lời thay.', $reply['body']);
        // Retrying would spend the time Ollama needs inside the widget's wait.
        $this->assertSame(1, $this->chatCalls());
    }

    public function test_claude_loi_va_chua_cau_hinh_ollama_thi_bao_ban(): void
    {
        $this->claudeDown();

        $reply = $this->lastBot($this->asVisitor()->ask(self::QUESTION)->assertOk());

        $this->assertSame(SupportAssistant::BUSY, $reply['body']);
        $this->assertSame('ANTHROPIC_API_KEY is not set.', $this->lastTrace()['error']);
    }

    public function test_claude_va_ollama_cung_loi_thi_bao_ban_va_trace_giu_ca_hai_ly_do(): void
    {
        $this->claudeFails(401, 'authentication_error', 'invalid x-api-key');
        $this->fakeOllama(new Response(500, [], 'model not found'));

        $reply = $this->lastBot($this->asVisitor()->ask(self::QUESTION)->assertOk());

        $this->assertSame(SupportAssistant::BUSY, $reply['body']);
        $error = $this->lastTrace()['error'];
        $this->assertStringContainsString('invalid x-api-key', $error);
        $this->assertStringContainsString('Ollama: Ollama answered HTTP 500', $error);
    }

    public function test_khong_co_key_claude_thi_hoi_thang_ollama_khong_ghi_loi(): void
    {
        Exceptions::fake();
        $this->claudeDown();
        $this->fakeOllama();

        $this->asVisitor()->ask(self::QUESTION)->assertOk();

        // Running on Ollama alone is a setup, not an incident to report on every question.
        Exceptions::assertNothingReported();
        $this->assertSame(ClaudeClient::NO_KEY, $this->lastTrace()['fallback_from']);
    }

    public function test_claude_loi_thi_bao_loi_roi_moi_hoi_ollama(): void
    {
        Exceptions::fake();
        $this->claudeFails(401, 'authentication_error', 'invalid x-api-key');
        $this->fakeOllama('Ollama trả lời thay.');

        $this->asVisitor()->ask(self::QUESTION)->assertOk();

        Exceptions::assertReported(AssistantUnavailable::class);
        $this->assertStringContainsString('invalid x-api-key', $this->lastTrace()['fallback_from']);
    }

    public function test_chon_ollama_thi_gom_nhom_cau_hoi_van_goi_claude_bang_model_claude(): void
    {
        $this->policyPage('Chính sách thanh toán', 'Thanh toán bằng MoMo hoặc VNPay.');
        $this->fakeClaude(['same_as' => 0]);
        $this->fakeOllama(['answered' => false]);
        app(ShopSettings::class)->setAssistantModel(ShopSettings::OLLAMA);

        $this->asVisitor()->ask('Có cho xem hàng trước khi nhận không?')->assertOk();
        $this->asVisitor()->ask('Có bán phụ kiện dây giày không?')->assertOk();

        // The second question is grouped against the first, on Claude; "ollama" is no Claude model.
        $this->assertSame(1, $this->chatCalls());
        $this->assertSame(ShopSettings::DEFAULT_ASSISTANT_MODEL, end($this->claudeRequests)['model']);
    }

    public function test_ollama_tra_chu_thuong_hoac_bi_cat_giua_chung_thi_bao_ban(): void
    {
        app(ShopSettings::class)->setAssistantModel(ShopSettings::OLLAMA);
        $broken = [
            'Ollama returned no JSON answer.' => ['message' => ['content' => 'reply: Shop có gói quà.'], 'done_reason' => 'stop'],
            'Ollama stopped early: length.' => ['message' => ['content' => '{"reply": "Shop có'], 'done_reason' => 'length'],
        ];

        foreach ($broken as $error => $body) {
            $this->fakeOllama(new Response(200, ['Content-Type' => 'application/json'], (string) json_encode($body)));

            $reply = $this->lastBot($this->asVisitor()->ask(self::QUESTION)->assertOk());

            $this->assertSame(SupportAssistant::BUSY, $reply['body']);
            $this->assertSame($error, $this->lastTrace()['error']);
        }
    }

    public function test_may_ollama_tat_thi_bao_ban(): void
    {
        config(['services.ollama.url' => self::URL]);
        $handler = new MockHandler([new ConnectException('Connection refused', new Request('POST', self::URL.'/api/chat'))]);
        $this->app->instance(OllamaClient::class, new OllamaClient(new Guzzle(['handler' => HandlerStack::create($handler)])));
        app(ShopSettings::class)->setAssistantModel(ShopSettings::OLLAMA);

        $reply = $this->lastBot($this->asVisitor()->ask(self::QUESTION)->assertOk());

        $this->assertSame(SupportAssistant::BUSY, $reply['body']);
        $this->assertStringContainsString('Ollama did not answer: Connection refused', $this->lastTrace()['error']);
    }

    public function test_chon_ollama_ma_chua_co_url_thi_bao_ban(): void
    {
        $this->fakeClaude();
        app(ShopSettings::class)->setAssistantModel(ShopSettings::OLLAMA);

        $reply = $this->lastBot($this->asVisitor()->ask(self::QUESTION)->assertOk());

        $this->assertSame(SupportAssistant::BUSY, $reply['body']);
        $this->assertSame('OLLAMA_URL is not set.', $this->lastTrace()['error']);
        $this->assertSame(0, $this->chatCalls());
    }

    // ------------------------------------------------------------ warm-up

    public function test_nap_san_ollama_doc_dung_huong_dan_chung_ma_cau_tra_loi_dung(): void
    {
        $this->fakeOllama();
        app(ShopSettings::class)->setAssistantModel(ShopSettings::OLLAMA);

        $this->artisan('assistant:warm')->expectsOutputToContain('Đã nạp sẵn '.self::MODEL)->assertSuccessful();
        $warm = $this->lastOllamaBody();
        $this->asVisitor()->ask(self::QUESTION)->assertOk();
        $answer = $this->lastOllamaBody();

        // The cache only helps if the warm-up read exactly what an answer reads first.
        $this->assertSame($answer['messages'][0], $warm['messages'][0]);
        $this->assertSame($answer['options']['num_ctx'], $warm['options']['num_ctx']);
        $this->assertSame(1, $warm['options']['num_predict']);
        $this->assertArrayNotHasKey('format', $warm);
    }

    public function test_nap_san_khi_chua_cau_hinh_ollama_thi_khong_lam_gi(): void
    {
        $this->artisan('assistant:warm')->expectsOutputToContain('Chưa cấu hình OLLAMA_URL')->assertSuccessful();

        $this->assertSame([], $this->ollamaRequests);
    }

    public function test_nap_san_ollama_loi_thi_bao_that_bai(): void
    {
        $this->fakeOllama(new Response(500, [], 'model not found'));

        $this->artisan('assistant:warm')->expectsOutputToContain('Không nạp được '.self::MODEL)->assertFailed();
    }

    public function test_lich_nap_san_ollama_chi_chay_khi_da_cau_hinh(): void
    {
        $warm = collect(app(Schedule::class)->events())
            ->first(fn (Event $event) => str_contains((string) $event->command, 'assistant:warm'));

        $this->assertNotNull($warm);
        $this->assertTrue($warm->withoutOverlapping);
        $this->assertFalse($warm->filtersPass($this->app));

        config(['services.ollama.url' => self::URL]);
        $this->assertTrue($warm->filtersPass($this->app));
    }

    // ------------------------------------------------------------- admin

    public function test_admin_chon_ollama_trong_cau_hinh(): void
    {
        $admin = $this->shopInfoAdmin();

        $this->actingAs($admin)->put(route('setting.update_assistant'), ['assistant_model' => ShopSettings::OLLAMA, 'idle_close_hours' => 24])
            ->assertRedirect(route('setting.edit').'#tab-tro-ly');

        $this->assertSame(ShopSettings::OLLAMA, app(ShopSettings::class)->assistantModel());
        $this->actingAs($admin)->get(route('setting.edit'))
            ->assertOk()
            ->assertSee('<option value="ollama" selected>', false)
            ->assertSee('Chưa có OLLAMA_URL trong file .env nên trợ lý đang báo bận');
    }

    public function test_cau_hinh_bao_ollama_dang_du_phong_hay_dang_tra_loi_thay(): void
    {
        $admin = $this->shopInfoAdmin();
        $this->fakeOllama();

        // No Claude key: every question already goes to Ollama.
        $this->actingAs($admin)->get(route('setting.edit'))
            ->assertOk()
            ->assertSee('Chưa có ANTHROPIC_API_KEY trong file .env nên Ollama ('.self::MODEL.') đang trả lời mọi câu hỏi.')
            ->assertDontSee('trợ lý đang báo bận');

        config(['services.anthropic.key' => self::CLAUDE_KEY]);
        $this->actingAs($admin)->get(route('setting.edit'))
            ->assertOk()
            ->assertSee('Ollama: '.self::MODEL.', dự phòng khi Claude lỗi.')
            ->assertDontSee('alert-info', false);
    }

    public function test_cau_hinh_bao_khong_co_du_phong_khi_chua_cau_hinh_ollama(): void
    {
        $admin = $this->shopInfoAdmin();
        config(['services.anthropic.key' => self::CLAUDE_KEY]);

        $this->actingAs($admin)->get(route('setting.edit'))
            ->assertOk()
            ->assertSee('Chưa cấu hình Ollama (OLLAMA_URL) nên không có dự phòng khi Claude lỗi.')
            ->assertDontSee('Chưa có ANTHROPIC_API_KEY');
    }

    public function test_cau_hinh_bao_dang_goi_thang_anthropic(): void
    {
        config(['services.anthropic.key' => self::CLAUDE_KEY]);
        app(ShopSettings::class)->setAssistantModel('claude-sonnet-5-5');

        $this->actingAs($this->shopInfoAdmin())->get(route('setting.edit'))
            ->assertOk()
            ->assertSeeInOrder(['Direct', 'claude-sonnet-5-5']);
    }

    public function test_cau_hinh_bao_dang_goi_claude_qua_cong_trung_gian(): void
    {
        config(['services.anthropic.key' => self::CLAUDE_KEY, 'services.anthropic.url' => 'https://gateway.test', 'services.anthropic.model_prefix' => 'cc/']);

        $this->actingAs($this->shopInfoAdmin())->get(route('setting.edit'))
            ->assertOk()
            ->assertSeeInOrder(['Proxy', 'cc/'.ShopSettings::DEFAULT_ASSISTANT_MODEL.' · gateway.test']);
    }

    public function test_cau_hinh_bao_dang_goi_ollama_khi_chon_ollama_hoac_chua_co_key_claude(): void
    {
        $admin = $this->shopInfoAdmin();
        $this->fakeOllama();
        $this->claudeDown();
        $ollama = ['Self-hosted', self::MODEL];

        $this->actingAs($admin)->get(route('setting.edit'))->assertOk()->assertSeeInOrder($ollama);

        config(['services.anthropic.key' => self::CLAUDE_KEY]);
        app(ShopSettings::class)->setAssistantModel(ShopSettings::OLLAMA);
        $this->actingAs($admin)->get(route('setting.edit'))->assertOk()->assertSeeInOrder($ollama);
    }

    public function test_cau_hinh_bao_chua_co_model_nao_khi_khong_co_key_lan_ollama(): void
    {
        $this->claudeDown();

        $this->actingAs($this->shopInfoAdmin())->get(route('setting.edit'))
            ->assertOk()
            ->assertSeeInOrder(['Offline', 'trợ lý đang báo bận']);
    }

    // -------------------------------------------------------------- eval

    public function test_danh_gia_tro_ly_voi_ollama_khong_can_key_claude(): void
    {
        $this->claudeDown();
        $this->fakeOllama('Shop không có gói quà.');

        $this->artisan('assistant:eval', ['--model' => ShopSettings::OLLAMA, '--cases' => $this->casesFile([
            ['question' => self::QUESTION, 'answered' => true, 'contains' => ['gói quà']],
        ])])
            ->expectsOutputToContain('Chạy 1 câu hỏi với ollama/'.self::MODEL.'.')
            ->expectsOutputToContain('1/1 câu đạt')
            ->assertSuccessful();
    }

    public function test_danh_gia_chon_ollama_ma_chua_co_url_thi_dung_truoc_khi_hoi(): void
    {
        $this->artisan('assistant:eval', ['--model' => ShopSettings::OLLAMA])
            ->expectsOutputToContain('Chưa có OLLAMA_URL')
            ->assertFailed();
    }

    public function test_danh_gia_claude_khong_lay_ollama_du_phong(): void
    {
        $this->claudeFails(401, 'authentication_error', 'invalid x-api-key');
        $this->fakeOllama('Ollama trả lời thay.');

        // The eval measures the model asked for; a fallback answer would pass for Claude's.
        $this->artisan('assistant:eval', ['--model' => 'claude-haiku-5-5', '--cases' => $this->casesFile([
            ['question' => self::QUESTION, 'answered' => true],
        ])])
            ->expectsOutputToContain('0/1 câu đạt')
            ->assertFailed();
        $this->assertSame([], $this->ollamaRequests);
    }

    /**
     * @param  array<int, array<string, mixed>>  $cases
     */
    private function casesFile(array $cases): string
    {
        $path = storage_path('framework/testing/ollama-eval-'.uniqid().'.php');
        file_put_contents($path, '<?php return '.var_export($cases, true).';');
        $this->beforeApplicationDestroyed(fn () => is_file($path) && unlink($path));

        return $path;
    }
}
