<?php

declare(strict_types=1);

use Datomatic\LaravelDatabaseMcp\Support\ColumnMask;

it('redacts a value', function (): void {
    expect(ColumnMask::fromConfig('redact')->apply('secret'))->toBe('***');
});

it('keeps only the last characters with partial', function (): void {
    expect(ColumnMask::fromConfig('partial')->apply('3331234567'))->toBe('*******567');
});

it('never reveals more than a third of a short value with partial', function (): void {
    expect(ColumnMask::fromConfig('partial')->apply('12345'))->toBe('****5')
        ->and(ColumnMask::fromConfig('partial')->apply('ab'))->toBe('**');
});

it('honours a custom number of visible characters', function (): void {
    expect(ColumnMask::fromConfig(['strategy' => 'partial', 'visible' => 2])->apply('IT60X0542811101000000123456'))
        ->toBe('*************************56');
});

it('masks the local part of an email', function (): void {
    expect(ColumnMask::fromConfig('email')->apply('mario.rossi@acme.it'))->toBe('m***@acme.it');
});

it('redacts a value that is not an email with the email strategy', function (string $value): void {
    expect(ColumnMask::fromConfig('email')->apply($value))->toBe('***');
})->with(['not-an-email', '@acme.it']);

it('hashes to a stable keyed pseudonym', function (): void {
    config()->set('database-mcp.mask_key', 'key-one');
    $mask = ColumnMask::fromConfig('hash');

    $token = $mask->apply('RSSMRA80A01H501U');

    expect($token)->toHaveLength(16)
        ->and($mask->apply('RSSMRA80A01H501U'))->toBe($token)
        ->and($mask->apply('VRDLGU85B02F205X'))->not->toBe($token);

    config()->set('database-mcp.mask_key', 'key-two');

    expect($mask->apply('RSSMRA80A01H501U'))->not->toBe($token);
});

it('falls back to the app key for hashing', function (): void {
    config()->set('database-mcp.mask_key');
    config()->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));

    expect(ColumnMask::fromConfig('hash')->apply('value'))->toHaveLength(16);
});

it('refuses to hash without a key', function (): void {
    config()->set('database-mcp.mask_key');
    config()->set('app.key', '');

    ColumnMask::fromConfig('hash')->apply('value');
})->throws(RuntimeException::class, 'The "hash" mask needs a key');

it('keeps null values null', function (string $strategy): void {
    expect(ColumnMask::fromConfig($strategy)->apply(null))->toBeNull();
})->with(ColumnMask::STRATEGIES);

it('masks numeric values', function (): void {
    expect(ColumnMask::fromConfig('partial')->apply(3331234567))->toBe('*******567');
});

it('falls back to redact for an unknown strategy', function (): void {
    $mask = ColumnMask::fromConfig(['strategy' => 'typo', 'searchable' => true]);

    expect($mask->strategy)->toBe('redact')
        ->and($mask->searchable)->toBeTrue()
        ->and($mask->apply('secret'))->toBe('***');
});

it('is not searchable unless enabled', function (): void {
    expect(ColumnMask::fromConfig('email')->searchable)->toBeFalse();
});

it('masks only the configured keys of a JSON document', function (): void {
    $mask = ColumnMask::fromConfig(['keys' => [
        'name' => 'redact',
        'email' => 'email',
        'mobile' => ['strategy' => 'partial', 'visible' => 2],
    ]]);

    expect($mask->apply('{"name":"Mario","email":"mario@acme.it","mobile":"3479876543","seats":3,"price":10.0,"tags":[],"meta":{}}'))
        ->toBe('{"name":"***","email":"m***@acme.it","mobile":"********43","seats":3,"price":10.0,"tags":[],"meta":{}}');
});

it('matches a bare key at any depth and a dotted pattern on the full path', function (): void {
    $mask = ColumnMask::fromConfig(['keys' => ['email' => 'redact', 'items.*.name' => 'redact']]);

    expect($mask->apply('{"name":"Acme","billing":{"email":"a@b.it"},"items":[{"name":"Mario"}]}'))
        ->toBe('{"name":"Acme","billing":{"email":"***"},"items":[{"name":"***"}]}');
});

it('redacts a matched object as a whole and keeps a matched null', function (): void {
    $mask = ColumnMask::fromConfig(['keys' => ['holder' => 'redact', 'email' => 'email']]);

    expect($mask->apply('{"holder":{"name":"Mario"},"email":null}'))->toBe('{"holder":"***","email":null}');
});

it('redacts the whole value when it is not a JSON object or array', function (string $value): void {
    expect(ColumnMask::fromConfig(['keys' => ['email' => 'email']])->apply($value))->toBe('***');
})->with(['not json', '"mario@acme.it"', '42', '{"email":"mario@acme.it"', '"{\\"email\\":\\"mario@acme.it\\"}"']);

it('redacts the whole value when the key list is empty or malformed', function (mixed $keys): void {
    expect(ColumnMask::fromConfig(['keys' => $keys])->apply('{"email":"mario@acme.it"}'))->toBe('***');
})->with([[[]], ['email'], [['email']]]);

it('redacts a key with a malformed mask', function (): void {
    expect(ColumnMask::fromConfig(['keys' => ['email' => true]])->apply('{"email":"mario@acme.it"}'))->toBe('{"email":"***"}');
});

it('never makes a JSON column masked by key searchable', function (): void {
    expect(ColumnMask::fromConfig(['keys' => ['email' => 'email'], 'searchable' => true])->searchable)->toBeFalse();
});
