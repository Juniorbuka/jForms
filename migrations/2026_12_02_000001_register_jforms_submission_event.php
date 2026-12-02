<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('system_eventnames')) {
            throw new RuntimeException('The system_eventnames table is required to register OnJFormsSubmission.');
        }

        DB::table('system_eventnames')->updateOrInsert(
            ['name' => 'OnJFormsSubmission'],
            [
                'service' => 5,
                'groupname' => 'jForms',
            ]
        );
    }

    public function down(): void
    {
        if (!Schema::hasTable('system_eventnames')) {
            return;
        }

        $eventId = DB::table('system_eventnames')
            ->where('name', 'OnJFormsSubmission')
            ->value('id');

        if ($eventId === null) {
            return;
        }

        if (Schema::hasTable('site_plugin_events')) {
            DB::table('site_plugin_events')->where('evtid', $eventId)->delete();
        }

        DB::table('system_eventnames')->where('id', $eventId)->delete();
    }
};
