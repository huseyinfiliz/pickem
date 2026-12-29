<?php

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

return Migration::createTableIfNotExists('pickem_picks', function (Blueprint $table) {
    $table->increments('id');
    $table->unsignedInteger('user_id');
    $table->unsignedInteger('event_id');
    $table->enum('selected_outcome', ['home', 'away', 'draw']);
    $table->boolean('is_correct')->nullable();
    $table->timestamps();

    $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
    $table->foreign('event_id')->references('id')->on('pickem_events')->onDelete('cascade');

    // Unique constraint: one pick per user per event.
    $table->unique(['user_id', 'event_id']);
});
