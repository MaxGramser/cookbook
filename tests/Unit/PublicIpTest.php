<?php

use App\Support\Http\PublicIp;

test('ordinary public addresses are accepted', function (string $ip) {
    expect(PublicIp::isPublic($ip))->toBeTrue();
})->with([
    '8.8.8.8',
    '93.184.216.34',
    '172.32.0.1',
    '2606:4700:4700::1111',
    '2a00:1450:4007:80e::200e',
]);

test('addresses only this server can reach are refused', function (string $ip) {
    expect(PublicIp::isPublic($ip))->toBeFalse();
})->with([
    'loopback' => '127.0.0.1',
    'loopback, elsewhere in the block' => '127.8.9.10',
    'this network' => '0.0.0.0',
    'private 10/8' => '10.1.2.3',
    'private 172.16/12' => '172.31.255.254',
    'private 192.168/16' => '192.168.1.1',
    'link-local' => '169.254.10.20',
    'cloud metadata' => '169.254.169.254',
    'carrier NAT' => '100.64.0.1',
    'carrier NAT metadata' => '100.100.100.200',
    'multicast' => '224.0.0.1',
    'broadcast' => '255.255.255.255',
    'IPv6 loopback' => '::1',
    'IPv6 unspecified' => '::',
    'IPv6 link-local' => 'fe80::1',
    'IPv6 unique local' => 'fc00::1',
    'IPv6 metadata' => 'fd00:ec2::254',
    'IPv6 multicast' => 'ff02::1',
    'IPv4 mapped loopback' => '::ffff:127.0.0.1',
    'IPv4 mapped metadata' => '::ffff:169.254.169.254',
    'IPv4 mapped, even when public' => '::ffff:8.8.8.8',
    'NAT64 loopback' => '64:ff9b::7f00:1',
    '6to4 loopback' => '2002:7f00:1::',
    'Teredo' => '2001:0:4136:e378:8000:63bf:3fff:fdd2',
    'documentation' => '2001:db8::1',
]);

test('anything that is not an IP address is refused', function (string $value) {
    expect(PublicIp::isPublic($value))->toBeFalse();
})->with([
    '',
    'localhost',
    'example.com',
    '127.1',
    '0x7f000001',
    '2130706433',
    '1.2.3.4/8',
]);
