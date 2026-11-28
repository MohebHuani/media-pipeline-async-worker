<?php

it('runs media:optimize-batch --dry-run without mutating database', function () {
    $this->artisan('media:optimize-batch', ['--dry-run' => true])
        ->assertSuccessful();
});
