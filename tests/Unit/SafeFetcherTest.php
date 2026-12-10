<?php

use App\Support\Http\SafeFetcher;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class);

/**
 * @param  array<string, list<string>>  $hosts
 */
function fetcher(array $hosts = []): SafeFetcher
{
    return new SafeFetcher(fn (string $host): array => $hosts[$host] ?? ['93.184.216.34']);
}

test('it fetches a public page', function () {
    Http::fake(['example.com/*' => Http::response('<html>hello</html>')]);

    $body = fetcher()->get('https://example.com/recipe?x=1', ['User-Agent' => 'test'], 1024);

    expect($body)->toBe('<html>hello</html>');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://example.com/recipe?x=1'
        && $request->hasHeader('User-Agent', 'test'));
});

test('the connection is pinned to the checked addresses, with a timeout and without automatic redirects', function () {
    $seen = [];
    Http::fake(function (Request $request, array $options) use (&$seen) {
        $seen = $options;

        return Http::response('ok');
    });

    fetcher(['example.com' => ['93.184.216.34', '2606:2800:220:1:248:1893:25c8:1946']])
        ->get('https://example.com/a', [], 1024);

    expect($seen['curl'][CURLOPT_RESOLVE])->toBe(['example.com:443:93.184.216.34,2606:2800:220:1:248:1893:25c8:1946']);
    expect($seen['allow_redirects'])->toBeFalse();
    expect($seen['timeout'])->toBe(20);
    expect($seen['connect_timeout'])->toBe(10);

    fetcher()->get('http://example.com:8080/a', [], 1024);

    expect($seen['curl'][CURLOPT_RESOLVE])->toBe(['example.com:8080:93.184.216.34']);
});

test('it refuses anything that is not http or https', function (string $url) {
    Http::fake();

    expect(fn () => fetcher()->get($url, [], 1024))->toThrow(RuntimeException::class, 'Deze URL kan niet worden opgehaald.');

    Http::assertNothingSent();
})->with([
    'file:///etc/passwd',
    'ftp://example.com/file',
    'gopher://example.com:6379/_INFO',
    'dict://example.com:11211/stats',
    'php://filter/resource=/etc/passwd',
    'data:text/plain;base64,aGVsbG8=',
    '//example.com/no-scheme',
    '/just/a/path',
    'not a url',
    '',
]);

test('it refuses URLs that carry credentials', function () {
    Http::fake();

    expect(fn () => fetcher()->get('https://user:secret@example.com/', [], 1024))
        ->toThrow(RuntimeException::class, 'Deze URL kan niet worden opgehaald.');
    expect(fn () => fetcher()->get('https://example.com@127.0.0.1/', [], 1024))
        ->toThrow(RuntimeException::class, 'Deze URL kan niet worden opgehaald.');

    Http::assertNothingSent();
});

test('it refuses addresses that are not public', function (string $url) {
    Http::fake();

    expect(fn () => fetcher()->get($url, [], 1024))->toThrow(RuntimeException::class, 'Deze URL kan niet worden opgehaald.');

    Http::assertNothingSent();
})->with([
    'loopback' => 'http://127.0.0.1/',
    'loopback with port' => 'http://127.0.0.1:6379/',
    'loopback with trailing dot' => 'http://127.0.0.1./',
    'private' => 'http://10.0.0.5/admin',
    'private 192.168' => 'https://192.168.1.1/',
    'cloud metadata' => 'http://169.254.169.254/latest/meta-data/',
    'unspecified' => 'http://0.0.0.0/',
    'IPv6 loopback' => 'http://[::1]/',
    'IPv6 link-local' => 'http://[fe80::1]/',
    'IPv6 unique local' => 'http://[fd00:ec2::254]/',
    'IPv4 mapped loopback' => 'http://[::ffff:127.0.0.1]/',
    'short IPv4 spelling' => 'http://127.1/',
    'decimal IPv4 spelling' => 'http://2130706433/',
    'hex IPv4 spelling' => 'http://0x7f.0.0.1/',
    'octal IPv4 spelling' => 'http://0177.0.0.1/',
]);

test('it refuses a host that resolves to an address that is not public', function (array $addresses) {
    Http::fake();

    expect(fn () => fetcher(['internal.example.com' => $addresses])->get('https://internal.example.com/', [], 1024))
        ->toThrow(RuntimeException::class, 'Deze URL kan niet worden opgehaald.');

    Http::assertNothingSent();
})->with([
    'loopback' => [['127.0.0.1']],
    'private' => [['10.0.0.5']],
    'metadata' => [['169.254.169.254']],
    'IPv6 loopback' => [['::1']],
    'one public and one private address' => [['93.184.216.34', '192.168.1.10']],
    'not an address at all' => [['localhost']],
]);

test('it refuses a host that does not resolve', function () {
    Http::fake();

    expect(fn () => fetcher(['nowhere.example.com' => []])->get('https://nowhere.example.com/', [], 1024))
        ->toThrow(RuntimeException::class, 'de host is niet gevonden');

    Http::assertNothingSent();
});

test('localhost is refused by its address when DNS is really asked', function () {
    Http::fake();

    expect(fn () => (new SafeFetcher)->get('http://localhost/', [], 1024))->toThrow(RuntimeException::class);

    Http::assertNothingSent();
});

test('it follows redirects to public hosts, also relative ones', function () {
    Http::fake([
        'http://example.com/start' => Http::response('', 301, ['Location' => 'https://www.example.com/start']),
        'https://www.example.com/start' => Http::response('', 302, ['Location' => '/final?page=2']),
        'https://www.example.com/final?page=2' => Http::response('the end'),
    ]);

    expect(fetcher()->get('http://example.com/start', [], 1024))->toBe('the end');

    Http::assertSentCount(3);
});

test('every redirect hop is checked again', function (string $location) {
    Http::fake([
        'https://example.com/start' => Http::response('', 302, ['Location' => $location]),
        '*' => Http::response('secret'),
    ]);

    expect(fn () => fetcher(['internal.example.com' => ['10.0.0.5']])->get('https://example.com/start', [], 1024))
        ->toThrow(RuntimeException::class, 'Deze URL kan niet worden opgehaald.');

    Http::assertSentCount(1);
})->with([
    'to loopback' => 'http://127.0.0.1/server-status',
    'to cloud metadata' => 'http://169.254.169.254/latest/meta-data/',
    'to IPv6 loopback' => 'http://[::1]/',
    'to a host that resolves privately' => 'https://internal.example.com/',
    'to a local file' => 'file:///etc/passwd',
    'to another protocol' => 'gopher://example.com:6379/_INFO',
]);

test('it gives up after five redirects', function () {
    Http::fake(['*' => Http::response('', 302, ['Location' => 'https://example.com/again'])]);

    expect(fn () => fetcher()->get('https://example.com/start', [], 1024))
        ->toThrow(RuntimeException::class, 'Deze URL verwijst te vaak door.');

    Http::assertSentCount(6);
});

test('it refuses a body over the size limit', function () {
    Http::fake(['*' => Http::response(str_repeat('a', 1025))]);

    expect(fn () => fetcher()->get('https://example.com/big', [], 1024))
        ->toThrow(RuntimeException::class, 'De pagina is te groot om op te halen.');
});

test('a body exactly at the size limit is fine', function () {
    Http::fake(['*' => Http::response(str_repeat('a', 1024))]);

    expect(strlen(fetcher()->get('https://example.com/ok', [], 1024)))->toBe(1024);
});

test('the download is cut off as soon as the limit is passed', function () {
    $write = null;
    Http::fake(function (Request $request, array $options) use (&$write) {
        $write = $options['curl'][CURLOPT_WRITEFUNCTION];

        return Http::response('');
    });

    fetcher()->get('https://example.com/stream', [], 10);

    expect($write(null, '12345'))->toBe(5);
    expect($write(null, '67890'))->toBe(5);
    expect($write(null, 'x'))->toBe(0);
});

test('an error status is reported', function () {
    Http::fake(['*' => Http::response('nope', 404)]);

    expect(fn () => fetcher()->get('https://example.com/missing', [], 1024))
        ->toThrow(RuntimeException::class, 'URL gaf status 404.');
});

test('a failed connection is reported', function () {
    Http::fake(['*' => Http::failedConnection()]);

    expect(fn () => fetcher()->get('https://example.com/down', [], 1024))
        ->toThrow(RuntimeException::class, 'Kon de URL niet ophalen');
});
