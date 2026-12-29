<?php

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

return Migration::createTableIfNotExists('pickem_weeks', function (Blueprint $table) {
    $table->increments('id');
    $table->string('name');
    $table->unsignedInteger('season_id')->nullable();
    $table->integer('week_number')->nullable();
    $table->date('start_date')->nullable();
    $table->date('end_date')->nullable();
    $table->timestamps();

    $table->foreign('season_id')->references('id')->on('pickem_seasons')->onDelete('cascade');
});
