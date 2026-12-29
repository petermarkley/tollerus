<?php

namespace PeterMarkley\Tollerus\Domain\Morphology\DTO;

use PeterMarkley\Tollerus\Enums\MorphRulePatternType;
use PeterMarkley\Tollerus\Enums\MorphRuleTargetType;
use PeterMarkley\Tollerus\Models\InflectionRow;

final class AutoInflectorInput
{
    public function __construct(
        public string $base,
        public string $particle,
        public array $baseRegExs,
        public array $particleRegExs,
        public string $template,
    ) {}

    /**
     * This DTO for the AutoInflector is expected to be used mainly
     * as a UI aid when inputting new entries in the dictionary. That
     * means that the actual base string(s) to be inflected may not
     * exist yet in the database anywhere, and must be passed in from
     * the calling context.
     *
     * A situation where it does pre-exist in the database implies a
     * partial/incomplete word entry, which is not supposed to happen
     * normally.
     *
     * Each `MorphRule` object represents one call to preg_replace().
     * The input for these calls can be either a base or particle,
     * and either its transliterated, phonemic, or native spelling.
     *
     * Each call to this DTO class collects the morph rules for one
     * base-particle pair. A single word form is expected to call it
     * 3 or more times, varying MorphRulePatternType and/or
     * neographyId each time.
     *
     * The DTO takes this form:
     * {
     *     "base" => <string>,
     *     "particle" => <string>,
     *     "baseRegExs" => [
     *         [
     *             "pattern" => <string>,
     *             "replacement" => <string>
     *         ],
     *         ...
     *     ],
     *     "particleRegExs" => [
     *         [
     *             "pattern" => <string>,
     *             "replacement" => <string>
     *         ],
     *         ...
     *     ],
     *     "template" => <string>
     * }
     */
    public static function fromRow(
        InflectionRow $row,
        string $base,
        MorphRulePatternType $type,
        /**
         * This is only used if $type = MorphRulePatternType::Native
         */
        int $neographyId = null,
    ): self
    {
        if ($row->src_particle === null) {
            throw new \LogicException('Can\'t auto-inflect with a null source particle.');
        }
        if ($type == MorphRulePatternType::Native && $neographyId === null) {
            throw new \InvalidArgumentException('AutoInflector called in Native mode with a null neographyId.');
        }
        $row->loadMissing([
            'sourceParticle.nativeSpellings',
            'morphRules',
        ]);
        $form = $row->sourceParticle;
        $particleString = match($type) {
            MorphRulePatternType::Transliterated => $form->transliterated,
            MorphRulePatternType::Phonemic => $form->phonemic,
            MorphRulePatternType::Native => $form
                ->nativeSpellings
                ->first(fn($t)=>$t->neography_id==$neographyId)
                ->spelling ?? null,
        };
        if ($particleString === null) {
            throw new \LogicException('The particle `Form` object has no native spelling!');
        }
        $rules = $row->morphRules;
        if ($type == MorphRulePatternType::Native) {
            $rules = $rules->where('neography_id', $neographyId);
        }
        $baseRegExs = $rules
            ->filter(fn($t) =>
                $t->pattern_type == $type &&
                $t->target_type == MorphRuleTargetType::BaseInput
            )->sortBy('order')
            ->map->only(['pattern', 'replacement'])
            ->toArray();
        $particleRegExs = $rules
            ->filter(fn($t) =>
                $t->pattern_type == $type &&
                $t->target_type == MorphRuleTargetType::ParticleInput
            )->sortBy('order')
            ->map->only(['pattern', 'replacement'])
            ->toArray();
        return new self(
            base: $base,
            particle: $particleString,
            baseRegExs: $baseRegExs,
            particleRegExs: $particleRegExs,
            template: $row->morph_template,
        );
    }
}