<?php

use App\Site\SitePages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The main site's pages live with the wiki's (kind "site"): the same
 * blocks, history and editor. An address is now unique per kind, so a
 * site page /setting and a wiki page /wiki/setting can both exist.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wiki_pages', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->unique(['kind', 'slug']);
            // Site pages: the home page section that lists it, and its place there.
            $table->string('section', 20)->nullable()->after('slug');
            $table->unsignedSmallInteger('position')->default(0)->after('section');
            // A main-site WordPress page folded into this wiki page (Moscow, Atharim).
            $table->unsignedBigInteger('site_wp_post_id')->nullable()->unique()->after('wp_post_id');
        });

        SitePages::seedMissing();
    }

    public function down(): void
    {
        $ids = DB::table('wiki_pages')->where('kind', 'site')->pluck('id');
        DB::table('wiki_revisions')->whereIn('wiki_page_id', $ids)->delete();
        DB::table('wiki_links')->whereIn('wiki_page_id', $ids)->delete();
        DB::table('wiki_pages')->whereIn('id', $ids)->delete();

        Schema::table('wiki_pages', function (Blueprint $table) {
            $table->dropUnique(['site_wp_post_id']);
            $table->dropColumn(['section', 'position', 'site_wp_post_id']);
            $table->dropUnique(['kind', 'slug']);
            $table->unique('slug');
        });
    }
};
