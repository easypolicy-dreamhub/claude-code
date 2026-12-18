<?php
declare(strict_types=1);
// TEST VERSION of mailer.php: the interface and the header-cleaning helpers are copied from the real file; mail goes to a file.
require_once __DIR__ . '/http.php';

interface Mailer
{
    public function send(string $to, string $subject, string $html, string $text): void;
}

function mail_clean(string $s): string
{
    return trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $s) ?? '');
}

final class MemoryMailer implements Mailer
{
    public array $sent = [];
    public bool $fail = false;

    public function send(string $to, string $subject, string $html, string $text): void
    {
        if ($this->fail) {
            throw new RuntimeException('simulated mail failure');
        }
        $this->sent[] = compact('to', 'subject', 'html', 'text');
    }
}

final class FileMailer implements Mailer
{
    public function __construct(private readonly string $file)
    {
    }

    public function send(string $to, string $subject, string $html, string $text): void
    {
        file_put_contents($this->file, json_encode(compact('to', 'subject', 'html', 'text')) . "\n", FILE_APPEND);
    }
}

function make_mailer(array $config): Mailer
{
    return new FileMailer((string)$config['mail']['file']);
}
