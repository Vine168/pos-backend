<?php

declare(strict_types=1);

it('runs unit tests without booting the framework', function () {
    expect(PHP_INT_SIZE)->toBe(8);
});
