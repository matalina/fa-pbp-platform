<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * FAbot's starting welcomes and sayings: the old IRC bot's own lines
 * (from the community's first-age-irc-bot), in place of the placeholder
 * lines the chat migration seeded. Repeats are on purpose: a line listed
 * more than once comes up more often. {name} is who FAbot is talking to.
 *
 * Only the placeholder lines are removed; anything staff added stays.
 */
return new class extends Migration
{
    private const PLACEHOLDERS = [
        'Welcome in, {name}. Mind the snow on your boots.',
        'Evening, {name}. The kettle is on.',
        'Ah, {name}. We were just talking about you.',
        'The Wheel turns, {name}. So do I.',
        'I am only a bot, {name}, but I am a very good listener.',
        'Ask me again after the lattice comes back.',
        'Moscow keeps its secrets. So do I.',
    ];

    private const WELCOMES = [
        '{name}, welcome back!',
        "{name}, what's new?",
        'Howdy, {name}!',
        'Oh, no! Not {name} again.',
        'Hey there, {name}!',
        "What's happenin', {name}?",
        'Hi, {name}!',
        "Here's {name}!",
        'Greetings and salutations, {name}!',
        'Oh, no! Not {name} again.',
        'Oh, yoohoo, {name}!',
        'Aloha, {name}!',
        'Hola, {name}!',
        '¿Qué pasa, {name}?',
        'Konnichiwa, {name}!',
        'Namaste, {name}!',
        'Oh, no! Not {name} again.',
        'Oh. Not you again.',
    ];

    private const SAYINGS = [
        'Huzzah!',
        "Wha'choo talkin' 'bout, Willis!",
        'Discretion is the greater part of valor.',
        'Everything you can imagine is real.',
        "I could agree with you but then we'd both be wrong.",
        'Fish and visitors stink after three days.',
        'Black Holes are where God divided by zero.',
        "I'd like to help you out. Which way did you come in?",
        'On the other hand, you have different fingers.',
        'Always remember to pillage BEFORE you burn.',
        'Procrastination is the greatest labor saving invention of all time.',
        "I don't suffer from insanity. I enjoy every minute of it.",
    ];

    public function up(): void
    {
        DB::table('chat_bot_lines')->whereIn('text', self::PLACEHOLDERS)->delete();

        $now = now();
        $rows = [];

        foreach (['welcome' => self::WELCOMES, 'saying' => self::SAYINGS] as $kind => $lines) {
            // Staff already have their own lines of this kind: leave them be.
            if (DB::table('chat_bot_lines')->where('kind', $kind)->exists()) {
                continue;
            }

            foreach ($lines as $text) {
                $rows[] = ['kind' => $kind, 'text' => $text, 'created_at' => $now, 'updated_at' => $now];
            }
        }

        if ($rows !== []) {
            DB::table('chat_bot_lines')->insert($rows);
        }
    }

    public function down(): void
    {
        DB::table('chat_bot_lines')->whereIn('text', [...self::WELCOMES, ...self::SAYINGS])->delete();
    }
};
