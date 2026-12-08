<?php

it('reports database and redis as up', function () {
    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertExactJson([
            'status' => 'ok',
            'checks' => ['database' => 'up', 'redis' => 'up'],
        ]);
});
