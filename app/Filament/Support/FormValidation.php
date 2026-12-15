<?php

namespace App\Filament\Support;

use Closure;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;

class FormValidation
{
    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $operation
     * @return TResult
     */
    public static function forSchema(Schema $form, Closure $operation): mixed
    {
        try {
            return $operation();
        } catch (ValidationException $exception) {
            $path = $form->getStatePath();
            $messages = [];
            foreach ($exception->errors() as $field => $errors) {
                $messages[filled($path) ? $path.'.'.$field : $field] = $errors;
            }

            throw ValidationException::withMessages($messages);
        }
    }
}
