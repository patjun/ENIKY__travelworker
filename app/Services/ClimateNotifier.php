<?php

namespace App\Services;

use App\Models\User;
use Filament\Notifications\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sends climate notifications to the bell of everyone who edits places, plus the user who started the action (review R13).
 */
class ClimateNotifier
{
    public const PERMISSION = 'edit places';

    /**
     * @param  string|null  $url  page the notification links to with an "Öffnen" button
     */
    public function notify(string $title, string $body, string $status, ?int $triggeredBy = null, ?string $url = null): void
    {
        $recipients = User::query()
            ->where(function (Builder $query): void {
                $query->whereHas('permissions', fn (Builder $permission): Builder => $permission->where('name', self::PERMISSION))
                    ->orWhereHas('roles.permissions', fn (Builder $permission): Builder => $permission->where('name', self::PERMISSION));
            })
            ->when($triggeredBy !== null, fn (Builder $query): Builder => $query->orWhere((new User)->getQualifiedKeyName(), $triggeredBy))
            ->get();

        foreach ($recipients as $recipient) {
            Notification::make()
                ->title($title)
                ->body(nl2br(e($body), false))
                ->status($status)
                ->actions($url === null ? [] : [Action::make('open')->label('Öffnen')->url($url)->markAsRead()])
                ->sendToDatabase($recipient);
        }
    }
}
