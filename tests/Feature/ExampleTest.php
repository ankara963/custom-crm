<?php

test('a guest is redirected to the sign-in page and receives a working login form', function (): void {
    $this->get('/')->assertRedirect(route('login'));
    $this->get('/login')->assertOk();
});
