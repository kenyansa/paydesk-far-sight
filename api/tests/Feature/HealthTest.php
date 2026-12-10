<?php

it('reports database and redis as up when redis is in use', function () {
    config(['queue.default' => 'redis']);

    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertExactJson([
            'status' => 'ok',
            'checks' => ['database' => 'up', 'redis' => 'up'],
        ]);
});

it('skips redis when nothing uses it', function () {
    config(['queue.default' => 'database', 'cache.default' => 'database', 'session.driver' => 'database']);

    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertExactJson([
            'status' => 'ok',
            'checks' => ['database' => 'up'],
        ]);
});
