<?php

/*
 * Author Louis Perez
 * Created on 15-10-2026-15h-20m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Enums\Goods\ProductDevelopment;

use App\Enums\EnumHelperTrait;

enum ProductDevelopmentStageEnum: string
{
    use EnumHelperTrait;

    case BRIEF               = 'brief';
    case CONCEPT             = 'concept';
    case PRODUCT_SPECS       = 'product_specs';
    case COMMERCIAL_TERMS    = 'commercial_terms';
    case PACK_CONTENT        = 'pack_content';
    case FORMULATION         = 'formulation';
    case ARTWORK             = 'artwork';
    case FINAL_APPROVAL      = 'final_approval';
    case ARTWORK_TO_SUPPLIER = 'artwork_to_supplier';
    case RELEASE_TO_PRODUCTION = 'release_to_production';

    public static function labels(): array
    {
        return [
            'brief'               => __('Brief'),
            'concept'             => __('Concept'),
            'product_specs'       => __('Product specs'),
            'commercial_terms'    => __('Commercial terms'),
            'pack_content'        => __('Pack content'),
            'formulation'         => __('Formulation & trial runs'),
            'artwork'             => __('Artwork'),
            'final_approval'      => __('Final approval'),
            'artwork_to_supplier' => __('Artwork to supplier'),
            'release_to_production' => __('Release to production'),
        ];
    }

    public function position(): int
    {
        return match ($this) {
            self::BRIEF => 1,
            self::CONCEPT => 2,
            self::PRODUCT_SPECS, self::COMMERCIAL_TERMS, self::PACK_CONTENT, self::FORMULATION => 3,
            self::ARTWORK => 4,
            self::FINAL_APPROVAL => 5,
            self::ARTWORK_TO_SUPPLIER => 6,
            self::RELEASE_TO_PRODUCTION => 7,
        };
    }

    /**
     * HELP-5300: the timeline groups the stages in three phases.
     */
    public function phase(): string
    {
        return match ($this) {
            self::BRIEF, self::CONCEPT, self::PRODUCT_SPECS, self::COMMERCIAL_TERMS, self::PACK_CONTENT, self::FORMULATION => 'development',
            self::ARTWORK, self::FINAL_APPROVAL => 'approval',
            self::ARTWORK_TO_SUPPLIER, self::RELEASE_TO_PRODUCTION => 'purchasing',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function phaseLabels(): array
    {
        return [
            'development' => __('Development'),
            'approval'    => __('Approval'),
            'purchasing'  => __('Purchasing'),
        ];
    }

    public function subPosition(): ?string
    {
        return match ($this) {
            self::PRODUCT_SPECS => 'a',
            self::COMMERCIAL_TERMS => 'b',
            self::PACK_CONTENT => 'c',
            self::FORMULATION => 'd',
            default => null,
        };
    }

    public function role(): ProductDevelopmentMemberRoleEnum
    {
        return match ($this) {
            self::BRIEF, self::FINAL_APPROVAL => ProductDevelopmentMemberRoleEnum::BUYER,
            self::PRODUCT_SPECS => ProductDevelopmentMemberRoleEnum::AGENT,
            self::COMMERCIAL_TERMS, self::ARTWORK_TO_SUPPLIER => ProductDevelopmentMemberRoleEnum::PURCHASING,
            self::PACK_CONTENT => ProductDevelopmentMemberRoleEnum::COMPLIANCE,
            self::CONCEPT, self::ARTWORK => ProductDevelopmentMemberRoleEnum::DESIGNER,
            self::FORMULATION, self::RELEASE_TO_PRODUCTION => ProductDevelopmentMemberRoleEnum::PRODUCTION,
        };
    }

    public function defaultDurationDays(): int
    {
        return (int) config('product_development.stage_duration_days.'.$this->value, 0);
    }

    /**
     * @return array<int, string>
     */
    public static function positionLabels(?ProductDevelopmentKindEnum $kind = null): array
    {
        return array_filter([
            1 => __('Brief'),
            2 => __('Concept'),
            3 => $kind === ProductDevelopmentKindEnum::RECIPE ? __('Specs and pack content') : __('Specs, terms and pack content'),
            4 => __('Artwork'),
            5 => __('Final approval'),
            6 => __('Artwork to supplier'),
            7 => $kind === ProductDevelopmentKindEnum::PRODUCT ? null : __('Release to production'),
            8 => __('Done'),
        ]);
    }

    public static function positionLabel(int $position, ?ProductDevelopmentKindEnum $kind = null): string
    {
        return self::positionLabels($kind)[$position] ?? (string) $position;
    }

    /**
     * Who owns the stage for a development of this kind: an in-house development has no agent, so its
     * production team fills in the product specs.
     */
    public function roleFor(ProductDevelopmentKindEnum $kind): ProductDevelopmentMemberRoleEnum
    {
        return $kind === ProductDevelopmentKindEnum::RECIPE && $this === self::PRODUCT_SPECS ? ProductDevelopmentMemberRoleEnum::PRODUCTION : $this->role();
    }

    /**
     * The stages a development of this kind goes through: only in-house developments have formulation & samples.
     *
     * @return array<int, self>
     */
    public static function forKind(ProductDevelopmentKindEnum $kind): array
    {
        return array_values(array_filter(self::cases(), fn (self $stage) => $kind === ProductDevelopmentKindEnum::RECIPE
            ? $stage !== self::COMMERCIAL_TERMS
            : !in_array($stage, [self::FORMULATION, self::RELEASE_TO_PRODUCTION], true)));
    }

    /**
     * The specs, terms, pack content and formulation stages run side by side at this position. A development can
     * still change between sourced and in-house until it moves past it.
     */
    public static function specsPosition(): int
    {
        return self::PRODUCT_SPECS->position();
    }

    public static function lastPosition(): int
    {
        return self::RELEASE_TO_PRODUCTION->position();
    }

    public static function donePosition(): int
    {
        return self::lastPosition() + 1;
    }

    /**
     * Where a development goes from a position: the next one its kind has, so a bought-in development, which has
     * no Release to production, goes from Artwork to supplier straight to Done.
     */
    public static function nextPosition(int $position, ProductDevelopmentKindEnum $kind): int
    {
        return collect(self::forKind($kind))
            ->map(fn (self $stage) => $stage->position())
            ->filter(fn (int $stagePosition) => $stagePosition > $position)
            ->min() ?? self::donePosition();
    }
}
