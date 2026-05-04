<?php

// app/Providers/QueueEventServiceProvider.php

namespace App\Providers;

use App\Http\Listeners\System\QueueToBatchLogSubscriber;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class QueueEventServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Important: subscribe the class (it has subscribe($events))
        Event::subscribe(QueueToBatchLogSubscriber::class);
    }
}
