<?php

use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

it('should early return when not in production', function () {
    App::shouldReceive('isProduction')->once()->andReturn(false);
    Http::fake();

    Request::validateCaptcha('secret', 'necso.example.com');

    Http::assertNothingSent();
});

describe('in production', function () {
    beforeEach(function () {
        App::shouldReceive('isProduction')->once()->andReturn(true);
        Request::macro('validate', fn() => ['captcha_token' => 'token']);
    });

    it('should accept the token when Google confirms the expected hostname', function () {
        Http::fake(['*' => Http::response(['success' => true, 'hostname' => 'necso.example.com'], 200)]);

        Request::validateCaptcha('secret', 'necso.example.com');

        Http::assertSent(
            fn(ClientRequest $request): bool => str_starts_with(
                $request->url(),
                'https://www.google.com/recaptcha/api/siteverify'
            ) &&
                $request['secret'] === 'secret' &&
                $request['response'] === 'token'
        );
    });

    it('should throw a bad request when Google does not confirm the expected hostname', function (array $response) {
        Http::fake(['*' => Http::response($response, 200)]);

        $validateCaptcha = fn() => Request::validateCaptcha('secret', 'necso.example.com');

        expect($validateCaptcha)->toThrow(
            BadRequestHttpException::class,
            'Por favor, realize a verificação do reCAPTCHA corretamente!'
        );
    })->with([
        'divergent hostname' => [['success' => true, 'hostname' => 'attacker.example.com']],
        'Google test key hostname' => [['success' => true, 'hostname' => 'testkey.google.com']],
        'missing hostname' => [['success' => true]],
        'boolean hostname' => [['success' => true, 'hostname' => true]],
        'unsuccessful response' => [['success' => false, 'hostname' => 'necso.example.com']],
        'response without success' => [['hostname' => 'necso.example.com']],
        'empty response' => [[]],
    ]);

    it('should throw a bad request when the expected hostname is empty', function () {
        Http::fake(['*' => Http::response(['success' => true, 'hostname' => ''], 200)]);

        $validateCaptcha = fn() => Request::validateCaptcha('secret', '');

        expect($validateCaptcha)->toThrow(
            BadRequestHttpException::class,
            'Por favor, realize a verificação do reCAPTCHA corretamente!'
        );
    });
});
