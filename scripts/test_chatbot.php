<?php

declare(strict_types=1);

$_SERVER['REQUEST_METHOD'] = 'POST';
$_SESSION = [];

$payload = [
    'message' => $argv[1] ?? 'What plants are on sale?',
    'page' => $argv[2] ?? 'home.html',
];

class TestPhpInputStream
{
    public $context;
    private int $position = 0;
    private string $data = '';

    public function stream_open(string $path, string $mode, int $options, ?string &$opened_path): bool
    {
        $this->data = json_encode($GLOBALS['__test_chatbot_payload'] ?? [], JSON_UNESCAPED_SLASHES) ?: '{}';
        $this->position = 0;
        return true;
    }

    public function stream_read(int $count): string
    {
        $chunk = substr($this->data, $this->position, $count);
        $this->position += strlen($chunk);
        return $chunk;
    }

    public function stream_eof(): bool
    {
        return $this->position >= strlen($this->data);
    }

    public function stream_stat(): array
    {
        return [];
    }
}

$GLOBALS['__test_chatbot_payload'] = $payload;
stream_wrapper_unregister('php');
stream_wrapper_register('php', TestPhpInputStream::class);

ob_start();
require dirname(__DIR__) . '/api/chatbot.php';
$output = ob_get_clean();

stream_wrapper_restore('php');

echo $output;
