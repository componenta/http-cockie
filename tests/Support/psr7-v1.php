<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/vendor/autoload.php';

use Componenta\Http\Cookie\CookieDefinition;
use Componenta\Http\Cookie\CookiePair;
use Componenta\Http\Cookie\Psr7\RequestCookies;
use Componenta\Http\Cookie\Psr7\ResponseCookies;
use Componenta\Http\Cookie\Psr7\ServerRequestCookies;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;

$request = (new ServerRequestFactory())->createServerRequest('GET', 'https://example.test/')
    ->withCookieParams(['sid' => 'fallback']);
if (ServerRequestCookies::get($request, 'sid') !== 'fallback') {
    throw new RuntimeException('Parsed cookie lookup failed.');
}
$updated = RequestCookies::set($request, CookiePair::fromValue('sid', 'wire +'));
if (ServerRequestCookies::get($updated, 'sid') !== 'wire +' || $request->hasHeader('Cookie')) {
    throw new RuntimeException('Wire mutation or request immutability failed.');
}
if (RequestCookies::remove($updated, 'sid')->hasHeader('Cookie')) {
    throw new RuntimeException('Wire removal failed.');
}
$logical = ServerRequestCookies::set($request, 'sid', 'updated');
if ($logical->hasHeader('Cookie') || ServerRequestCookies::get($logical, 'sid') !== 'updated') {
    throw new RuntimeException('Parsed source was not retained.');
}
$logicalWire = ServerRequestCookies::remove($updated, 'sid');
if (!$logicalWire->hasHeader('Cookie') || ServerRequestCookies::get($logicalWire, 'sid') !== null) {
    throw new RuntimeException('Wire source was not retained.');
}
$definition = new CookieDefinition('__Host-sid');
$response = (new ResponseFactory())->createResponse();
$updatedResponse = ResponseCookies::setExclusive($response, $definition->create('new'));
if (ResponseCookies::get($updatedResponse, $definition) !== $definition->create('new')->toHeader()
    || $response->hasHeader('Set-Cookie')) {
    throw new RuntimeException('Response mutation or immutability failed.');
}
if (ResponseCookies::expire($updatedResponse, $definition)->getHeader('Set-Cookie') !== [$definition->expire()->toHeader()]) {
    throw new RuntimeException('Cookie expiry failed.');
}
if (ResponseCookies::remove($updatedResponse, $definition)->hasHeader('Set-Cookie')) {
    throw new RuntimeException('Response removal failed.');
}

echo "PSR-7 1.0.1 integration passed.\n";

$shared = 'old';
$referenceRequest = (new ServerRequestFactory())->createServerRequest('GET', 'https://example.test/')
    ->withCookieParams(['sid' => &$shared, 'alias' => &$shared]);
$referenceUpdate = ServerRequestCookies::set($referenceRequest, 'sid', 'new');
if ($shared !== 'old'
    || $referenceRequest->getCookieParams() !== ['sid' => 'old', 'alias' => 'old']
    || $referenceUpdate->getCookieParams() !== ['sid' => 'new', 'alias' => 'old']) {
    throw new RuntimeException('Parsed cookie update modified the source request.');
}
