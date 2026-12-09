<?php

namespace HashtagCms\Listeners;

use HashtagCms\Events\CopyLangData;
use HashtagCms\Models\Lang;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Copies language content on the queue, so adding a language or using the Translator never holds the request.
 * A table that already has rows for the target language is skipped, so a retry finishes only what is left.
 */
class ProcessLangCopy implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 3;

    public int $timeout = 3600;



    /**
     * Create the event listener.
     *
     * @return void
     */
    public function __construct()
    {
        //
    }

    /**
     * Handle the event.
     *
     * @param  CopyLangData  $event
     * @return void
     */
    public function handle(CopyLangData $event)
    {
        $lang = new Lang();
        $lang->copyLangData($event->sourceLang, $event->targetLang, $event->tables);
    }
}
