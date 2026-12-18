<?php

namespace App\Console\Commands;

use App\Services\Assistant\AssistantUnavailable;
use App\Services\Assistant\OllamaClient;
use App\Services\Assistant\SupportAssistant;
use Illuminate\Console\Command;

class WarmAssistantModel extends Command
{
    protected $signature = 'assistant:warm';

    protected $description = 'Nạp sẵn model Ollama và phần hướng dẫn chung của trợ lý, để khách hỏi không phải chờ model đọc lại từ đầu';

    public function handle(SupportAssistant $assistant, OllamaClient $ollama): int
    {
        if (! $ollama->configured()) {
            $this->line('Chưa cấu hình OLLAMA_URL, không có gì để nạp.');

            return self::SUCCESS;
        }

        $started = hrtime(true);

        try {
            $assistant->warmOllama();
        } catch (AssistantUnavailable $e) {
            $this->error('Không nạp được '.$ollama->model().': '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('Đã nạp sẵn '.$ollama->model().' trong '.round((hrtime(true) - $started) / 1e9, 1).' giây.');

        return self::SUCCESS;
    }
}
