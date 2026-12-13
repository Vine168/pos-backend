<?php

declare(strict_types=1);

it('reports the application as up', function () {
    $this->get('/up')->assertOk();
});
