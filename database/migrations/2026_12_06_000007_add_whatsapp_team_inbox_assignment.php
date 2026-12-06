<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assistant_conversations', function (Blueprint $table): void {
            $table->foreignId('assigned_to_user_id')
                ->nullable()
                ->after('handoff_requested_at')
                ->constrained('users')
                ->nullOnDelete();

            $table->index(
                ['tenant_id', 'assigned_to_user_id', 'status'],
                'assistant_conversations_tenant_assignee_status_index',
            );
        });

        $permissionNames = [
            'whatsapp.inbox.view',
            'whatsapp.inbox.reply',
        ];

        foreach ($permissionNames as $name) {
            DB::table(config('permission.table_names.permissions'))->insertOrIgnore([
                'name' => $name,
                'guard_name' => 'web',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $roleIds = DB::table(config('permission.table_names.roles'))
            ->whereNotNull('tenant_id')
            ->whereIn('name', ['owner', 'manager', 'receptionist'])
            ->pluck('id');

        $permissionIds = DB::table(config('permission.table_names.permissions'))
            ->where('guard_name', 'web')
            ->whereIn('name', $permissionNames)
            ->pluck('id');

        $pivot = [];

        foreach ($roleIds as $roleId) {
            foreach ($permissionIds as $permissionId) {
                $pivot[] = [
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ];
            }
        }

        if ($pivot !== []) {
            DB::table(config('permission.table_names.role_has_permissions'))->insertOrIgnore($pivot);
        }

        app('cache')
            ->store(config('permission.cache.store') !== 'default' ? config('permission.cache.store') : null)
            ->forget(config('permission.cache.key'));
    }

    public function down(): void
    {
        $permissionTable = config('permission.table_names.permissions');
        $pivotTable = config('permission.table_names.role_has_permissions');
        $permissionIds = DB::table($permissionTable)
            ->where('guard_name', 'web')
            ->whereIn('name', ['whatsapp.inbox.view', 'whatsapp.inbox.reply'])
            ->pluck('id');

        if ($permissionIds->isNotEmpty()) {
            DB::table($pivotTable)->whereIn('permission_id', $permissionIds)->delete();
            DB::table($permissionTable)->whereIn('id', $permissionIds)->delete();
        }

        Schema::table('assistant_conversations', function (Blueprint $table): void {
            $table->dropIndex('assistant_conversations_tenant_assignee_status_index');
            $table->dropConstrainedForeignId('assigned_to_user_id');
        });

        app('cache')
            ->store(config('permission.cache.store') !== 'default' ? config('permission.cache.store') : null)
            ->forget(config('permission.cache.key'));
    }
};
