<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'web_access_enabled')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('web_access_enabled')->default(false)->after('status');
            });
        }

        DB::transaction(function () {
            $now = Carbon::now('Asia/Jakarta')->format('Y-m-d H:i:s');

            // A. Create or update user 'superadmin' in users without duplicating
            $existingSuper = DB::table('users')->where('username', 'superadmin')->first();

            if ($existingSuper) {
                DB::table('users')->where('id', $existingSuper->id)->update([
                    'position' => 'SUPERADMIN',
                    'status' => 'active',
                    'web_access_enabled' => true,
                    'password' => Hash::make('superadmin123'),
                    'updated_at' => $now,
                ]);
                $superadminId = $existingSuper->id;
            } else {
                $superadminId = DB::table('users')->insertGetId([
                    'username' => 'superadmin',
                    'fullname' => 'Super Administrator',
                    'position' => 'SUPERADMIN',
                    'status' => 'active',
                    'web_access_enabled' => true,
                    'password' => Hash::make('superadmin123'),
                    'created_by' => 'SYSTEM',
                    'created_at' => $now,
                ]);
            }

            // B. Set all existing master_menu rows to 'api', and ensure the 5 web routes are 'web'
            DB::table('master_menu')->update(['type' => 'api']);

            $webMenus = [
                ['menu_name' => 'Credits', 'route' => '/credits', 'endpoint' => 'credits', 'order' => 1, 'leading' => 'credit-card'],
                ['menu_name' => 'Monitoring Orders', 'route' => '/monitoring/orders', 'endpoint' => 'monitoring/orders', 'order' => 2, 'leading' => 'activity'],
                ['menu_name' => 'Users', 'route' => '/web/users', 'endpoint' => 'web/users', 'order' => 3, 'leading' => 'users'],
                ['menu_name' => 'Master Menus', 'route' => '/web/master-menus', 'endpoint' => 'web/master-menus', 'order' => 4, 'leading' => 'list'],
                ['menu_name' => 'Master Products', 'route' => '/web/master-products', 'endpoint' => 'web/master-products', 'order' => 5, 'leading' => 'package'],
            ];

            foreach ($webMenus as $menu) {
                $existingMenu = DB::table('master_menu')->where('route', $menu['route'])->first();

                if ($existingMenu) {
                    DB::table('master_menu')->where('id', $existingMenu->id)->update([
                        'type' => 'web',
                        'updated_by' => 'SYSTEM',
                        'updated_at' => $now,
                    ]);
                } else {
                    DB::table('master_menu')->insert([
                        'id' => Str::uuid()->toString(),
                        'menu_name' => $menu['menu_name'],
                        'route' => $menu['route'],
                        'endpoint' => $menu['endpoint'],
                        'type' => 'web',
                        'parent' => null,
                        'order' => $menu['order'],
                        'leading' => $menu['leading'],
                        'action' => null,
                        'status' => 'active',
                        'ability' => null,
                        'created_by' => 'SYSTEM',
                        'created_at' => $now,
                    ]);
                }
            }

            // C. Map superadmin to all type = 'web' menus in master_users_access_menu without duplicates
            $webMenuIds = DB::table('master_menu')
                ->where('type', 'web')
                ->whereNull('deleted_at')
                ->pluck('id');

            $superIdStr = (string) $superadminId;
            foreach ($webMenuIds as $menuId) {
                $alreadyMapped = DB::table('master_users_access_menu')
                    ->where('users_id', $superIdStr)
                    ->where('master_menu_id', $menuId)
                    ->whereNull('deleted_at')
                    ->exists();

                if (!$alreadyMapped) {
                    DB::table('master_users_access_menu')->insert([
                        'id' => Str::uuid()->toString(),
                        'master_menu_id' => $menuId,
                        'users_id' => $superIdStr,
                        'created_by' => 'SYSTEM',
                        'created_at' => $now,
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'web_access_enabled')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('web_access_enabled');
            });
        }
    }
};
