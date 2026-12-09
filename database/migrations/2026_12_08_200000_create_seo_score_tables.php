<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The three audit scores (INI-684): weights per formula version, and one stored record per score per audit.
 * Weights are v1.0 of the scoring spec (Update 2.0 on INI-672); tuning them means a new formula version.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('seo_score_configs', function (Blueprint $table) {
            $table->smallIncrements('id');
            $table->string('formula_version', 8)->unique();
            $table->jsonb('config');
            $table->timestampsTz();
        });

        Schema::create('seo_audit_scores', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('seo_audit_id');
            $table->foreign('seo_audit_id')->references('id')->on('seo_audits')->cascadeOnDelete();
            $table->string('score_key', 32);
            $table->string('formula_version', 8);
            $table->decimal('score', 5, 2)->nullable();
            $table->string('band', 16)->nullable();
            $table->string('gate', 64)->nullable();
            $table->decimal('margin', 5, 2)->nullable();
            $table->jsonb('components')->default('[]');
            $table->jsonb('missing')->default('[]');
            $table->jsonb('benchmark')->nullable();
            $table->jsonb('details')->nullable();
            $table->timestampsTz();
            $table->unique(['seo_audit_id', 'score_key']);
        });

        DB::table('seo_score_configs')->insert([
            'formula_version' => '1.0',
            'config'          => json_encode(self::VERSION_1),
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_audit_scores');
        Schema::dropIfExists('seo_score_configs');
    }

    private const array VERSION_1 = [
        'bands'            => ['weak' => 0, 'fair' => 40, 'good' => 70, 'excellent' => 90],
        'benchmark'        => ['min_domains' => 3, 'fallback_days' => 90],
        'authority_rating' => [
            'weights'               => ['link_power' => 0.70, 'link_health' => 0.30],
            'spam_threshold'        => 60,
            'top_referring_domains' => 1000,
        ],
        'visibility'       => [
            'weights' => ['organic' => 0.70, 'ai' => 0.30],
            'organic' => ['O1' => 0.40, 'O2' => 0.20, 'O3' => 0.40],
            'ai'      => ['A1' => 0.60, 'A2' => 0.40],
            'ctr'     => [1 => 0.30, 2 => 0.16, 3 => 0.10, 4 => 0.07, 5 => 0.05, 6 => 0.04, 7 => 0.03, 8 => 0.025, 9 => 0.02, 10 => 0.02, 20 => 0.01],
        ],
        'site_health'      => [
            'min_pages' => 50,
            'gates'     => ['homepage_unavailable' => 30, 'error_urls' => ['share' => 0.20, 'cap' => 40], 'homepage_not_https' => 60],
            // weight: one sub-group; types with their own weight: each type is its own sub-group.
            // The spec's derived checks (INI-679) use the crawler's issue types: indexable_blocked = noindex_in_sitemap,
            // canonical_to_non_200 = canonical_to_broken, hreflang_error = the hreflang errors; broken_internal_link is new
            'groups'    => [
                ['key' => 'page_errors', 'pillar' => 'technical', 'denominator' => 'all', 'weight' => 10, 'types' => ['http_4xx', 'http_5xx', 'fetch_failed', 'ssr_fallback']],
                ['key' => 'indexability', 'pillar' => 'technical', 'denominator' => 'all', 'weight' => 6, 'types' => ['non_indexable_with_clicks', 'noindex_in_sitemap']],
                ['key' => 'core_web_vitals', 'pillar' => 'technical', 'denominator' => 'field_data', 'types' => ['poor_lcp' => 2, 'poor_inp' => 2, 'poor_cls' => 2]],
                ['key' => 'broken_internal_links', 'pillar' => 'technical', 'weight' => 5, 'types' => ['broken_internal_link']],
                ['key' => 'canonical_errors', 'pillar' => 'technical', 'weight' => 4, 'types' => ['missing_canonical', 'conflicting_canonicals', 'canonical_to_broken']],
                ['key' => 'slow_response', 'pillar' => 'technical', 'weight' => 3, 'types' => ['slow_response']],
                ['key' => 'redirect_chains', 'pillar' => 'technical', 'weight' => 3, 'types' => ['redirect_chain']],
                ['key' => 'http_mixed_content', 'pillar' => 'technical', 'weight' => 3, 'types' => ['mixed_content', 'internal_http_links']],
                ['key' => 'internal_linking', 'pillar' => 'technical', 'weight' => 3, 'types' => ['orphan_page', 'no_internal_outlinks']],
                ['key' => 'broken_images', 'pillar' => 'technical', 'weight' => 2, 'types' => ['broken_images']],
                ['key' => 'sitemap', 'pillar' => 'technical', 'weight' => 2, 'types' => ['sitemap_non_200']],
                ['key' => 'broken_html', 'pillar' => 'technical', 'weight' => 2, 'types' => ['multiple_heads', 'multiple_bodies', 'head_tags_in_body']],
                ['key' => 'broken_external_links', 'pillar' => 'technical', 'weight' => 1, 'types' => ['broken_external_links']],
                ['key' => 'content_quality', 'pillar' => 'on_page', 'types' => ['exact_duplicate' => 5, 'low_content' => 5, 'near_duplicate' => 2]],
                ['key' => 'titles', 'pillar' => 'on_page', 'types' => ['missing_title' => 3, 'duplicate_title' => 5, 'multiple_titles' => 2]],
                ['key' => 'meta_descriptions', 'pillar' => 'on_page', 'types' => ['missing_meta_description' => 5, 'duplicate_meta_description' => 4]],
                ['key' => 'headings', 'pillar' => 'on_page', 'types' => ['missing_h1' => 4, 'multiple_h1' => 2]],
                ['key' => 'structured_data', 'pillar' => 'on_page', 'types' => ['invalid_structured_data' => 2, 'missing_product_structured_data' => 2]],
                ['key' => 'image_alt_text', 'pillar' => 'on_page', 'weight' => 3, 'types' => ['images_without_alt']],
                ['key' => 'hreflang', 'pillar' => 'on_page', 'weight' => 3, 'types' => ['hreflang_to_broken', 'hreflang_invalid_code', 'hreflang_conflicting_code', 'hreflang_missing_self', 'hreflang_missing_return']],
                ['key' => 'open_graph', 'pillar' => 'on_page', 'weight' => 1, 'types' => ['open_graph_missing']],
                ['key' => 'placeholder_text', 'pillar' => 'on_page', 'weight' => 1, 'types' => ['lorem_ipsum']],
                ['key' => 'length', 'pillar' => 'on_page', 'weight' => 1, 'types' => ['title_too_long', 'title_too_short', 'meta_description_too_long', 'meta_description_too_short']],
            ],
        ],
    ];
};
