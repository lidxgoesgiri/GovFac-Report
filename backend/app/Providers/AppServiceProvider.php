<?php

namespace App\Providers;

use App\Modules\Shared\Support\ApplicationInsights;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $insights = $this->app->make(ApplicationInsights::class);

        if (! $insights->enabled()) {
            return;
        }

        $this->app->make(ExceptionHandler::class)->reportable(fn (Throwable $exception) => $insights->exception($exception));

        // Sent after the response has left, so monitoring never slows a request down.
        Event::listen(RequestHandled::class, function (RequestHandled $event) use ($insights): void {
            if ($event->request->is('up')) {
                return;
            }

            $seconds = microtime(true) - (float) $event->request->server('REQUEST_TIME_FLOAT', microtime(true));

            $this->app->terminating(fn () => $insights->request($event->request, $event->response, max(0.0, $seconds)));
        });
    }
}
