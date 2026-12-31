<?php

namespace App\Providers;

use App\Http\Controllers\Repositories\Branch\BranchRepository;
use App\Http\Controllers\Repositories\Branch\BranchRepositoryInterface;
use App\Http\Controllers\Repositories\Collateral\CollateralInterface;
use App\Http\Controllers\Repositories\Collateral\CollateralRepository;
use App\Http\Controllers\Repositories\CollateralTransaction\CollateralTransactionInterface;
use App\Http\Controllers\Repositories\CollateralTransaction\CollateralTransactionRepository;
use App\Http\Controllers\Repositories\Menu\MenuRepository;
use App\Http\Controllers\Repositories\Menu\MenuRepositoryInterface;
use App\Http\Controllers\Repositories\Payment\PaymentInterface;
use App\Http\Controllers\Repositories\Payment\PaymentRepository;
use App\Http\Controllers\Repositories\Survey\SurveyInterface;
use App\Http\Controllers\Repositories\Survey\SurveyRepository;
use App\Http\Controllers\Repositories\TasksLogging\TasksInterface;
use App\Http\Controllers\Repositories\TasksLogging\TasksRepository;
use App\Http\Controllers\Repositories\Users\UserRepositories;
use App\Http\Controllers\Repositories\Users\UsersRepositoryInterface;
use App\Http\Master\MsFeeComponents\M_MsFeeComponents;
use App\Http\Master\MsRateRanges\M_MsRateRanges;
use App\Http\Master\MsRateSchemeFees\M_MsRateSchemeFees;
use App\Http\Master\MsRateSchemes\M_MsRateSchemes;
use App\Observers\RateMasterObserver;
use Carbon\Carbon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;


class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        date_default_timezone_set('Asia/Jakarta');
        Carbon::setLocale('id');

        $bindings = [
            UsersRepositoryInterface::class => UserRepositories::class,
            BranchRepositoryInterface::class => BranchRepository::class,
            MenuRepositoryInterface::class => MenuRepository::class,
            CollateralInterface::class => CollateralRepository::class,
            SurveyInterface::class => SurveyRepository::class,
            CollateralTransactionInterface::class => CollateralTransactionRepository::class,
            PaymentRepository::class => PaymentInterface::class
        ];

        foreach ($bindings as $interface => $implementation) {
            $this->app->bind($interface, $implementation);
        }
    }

    public function boot(): void
    {
        M_MsRateRanges::observe(RateMasterObserver::class);
        M_MsRateSchemes::observe(RateMasterObserver::class);
        M_MsFeeComponents::observe(RateMasterObserver::class);
        M_MsRateSchemeFees::observe(RateMasterObserver::class);

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });
    }
}
