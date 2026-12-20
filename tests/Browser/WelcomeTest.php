<?php

declare(strict_types=1);

it('has welcome page', function (): void {
    $page = visit('/');

    $page->assertSee('Start your SaaS with the hard parts already built.')
        ->assertSee('Everything in the box');
});
