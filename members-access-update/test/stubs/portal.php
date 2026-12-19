<?php
function portal_enabled(string $e): bool { return false; }
function portal_set(string $e, string $n, bool $on): void {}
function portal_off(string $e): void {}
function portal_enabled_emails(): array { return []; }
function portal_available(): bool { return false; }
