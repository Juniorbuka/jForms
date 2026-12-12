<?php

use Illuminate\Database\Migrations\Migration;
use Jevo\JForms\TokenSecret;

return new class extends Migration
{
    public function up(): void
    {
        TokenSecret::ensureGenerated();
    }

    public function down(): void
    {
        // Keep the key so rollback or reinstall cannot invalidate existing form tokens.
    }
};
