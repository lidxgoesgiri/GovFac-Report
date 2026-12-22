<?php

namespace App\Providers;

use App\Modules\Shared\Support\ApplicationInsights;
use App\Modules\Shared\Support\AzureBlobAdapter;
use App\Modules\Shared\Support\AzureIdentity;
use App\Modules\Shared\Support\AzureMailTransport;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use League\Flysystem\Filesystem;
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
        Storage::extend('azure-blob', function (Application $app, array $config): FilesystemAdapter {
            $adapter = new AzureBlobAdapter($app->make(AzureIdentity::class), $config['account'], $config['container']);

            return new FilesystemAdapter(new Filesystem($adapter, $config), $adapter, $config);
        });

        Mail::extend('azure', fn (array $config): AzureMailTransport => new AzureMailTransport($this->app->make(AzureIdentity::class), $config['endpoint']));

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
