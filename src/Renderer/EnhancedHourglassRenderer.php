<?php

declare(strict_types=1);

namespace EnhancedCharts\Renderer;

use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\Individual;

use function array_count_values;
use function array_filter;
use function array_key_exists;
use function array_merge;
use function array_values;
use function count;
use function in_array;

final class EnhancedHourglassRenderer
{
    private PersonBoxFormatter $formatter;

    public function __construct(PersonBoxFormatter $formatter)
    {
        $this->formatter = $formatter;
    }

    /**
     * @param array<string,string> $settings
     *
     * @return array<string,mixed>
     */
    public function render(Individual $root, array $settings): array
    {
        $stats = [
            'individuals_rendered'           => [],
            'families_rendered'              => [],
            'visual_card_xrefs'              => [],
            'private_or_unavailable_skipped' => 0,
            'loops_avoided'                  => 0,
            'duplicates_avoided'             => 0,
        ];

        $ancestor_depth   = max(0, (int) ($settings['ancestor_generations'] ?? '2') - 1);
        $descendant_depth = max(0, (int) ($settings['descendant_generations'] ?? '2') - 1);
        $include_spouses  = ($settings['include_spouses'] ?? '0') === '1';

        $this->recordIndividual($root, $stats);
        $this->recordVisualCard($root->xref(), $stats);

        $root_families = $this->buildDescendantFamilies(
            $root,
            $descendant_depth,
            [$root->xref()],
            [],
            $include_spouses,
            $settings,
            $stats,
            false
        );

        $ancestors = $this->buildAncestorBranches($root, $ancestor_depth, [$root->xref()], [], $settings, $stats);
        $visual_card_counts = array_count_values($stats['visual_card_xrefs']);
        $duplicate_visual_cards = array_filter(
            $visual_card_counts,
            static fn (int $count): bool => $count > 1
        );
        $family_unit_count = $this->countFamilyUnits($root_families) + $this->countAncestorFamilyUnits($ancestors);
        $connector_count   = $this->countDescendantConnectors($root_families) + $this->countAncestorConnectors($ancestors);

        return [
            'root'            => $this->formatter->format($root, $settings, true, 'root'),
            'ancestors'       => $ancestors,
            'root_families'   => $root_families,
            'stats'           => [
                'individual_count'             => count($stats['individuals_rendered']),
                'individual_xrefs'             => array_values($stats['individuals_rendered']),
                'family_count'                 => count($stats['families_rendered']),
                'family_xrefs'                 => array_values($stats['families_rendered']),
                'family_unit_count'            => $family_unit_count,
                'connector_count'              => $connector_count,
                'visual_card_count'            => count($stats['visual_card_xrefs']),
                'visual_card_counts'           => $visual_card_counts,
                'duplicate_visual_cards'       => $duplicate_visual_cards,
                'root_visual_card_count'       => $visual_card_counts[$root->xref()] ?? 0,
                'root_appears_once_visually'   => ($visual_card_counts[$root->xref()] ?? 0) === 1,
                'private_or_unavailable_skipped' => $stats['private_or_unavailable_skipped'],
                'loops_avoided'                => $stats['loops_avoided'],
                'duplicates_avoided'           => $stats['duplicates_avoided'],
            ],
        ];
    }

    /**
     * @param array<int,string> $person_path
     * @param array<int,string> $family_path
     * @param array<string,mixed> $stats
     * @param array<string,string> $settings
     *
     * @return array<int,array<string,mixed>>
     */
    private function buildAncestorBranches(Individual $person, int $remaining, array $person_path, array $family_path, array $settings, array &$stats): array
    {
        if ($remaining <= 0) {
            return [];
        }

        $branches = [];

        foreach ($person->childFamilies() as $family) {
            if (!$family instanceof Family) {
                $stats['private_or_unavailable_skipped']++;
                continue;
            }

            if (in_array($family->xref(), $family_path, true)) {
                $stats['loops_avoided']++;
                continue;
            }

            $this->recordFamily($family, $stats);
            $parents = [];

            foreach ($family->spouses() as $parent) {
                if (in_array($parent->xref(), $person_path, true)) {
                    $stats['loops_avoided']++;
                    continue;
                }

                $this->recordIndividual($parent, $stats);
                $this->recordVisualCard($parent->xref(), $stats);
                $parents[] = [
                    'person'   => $this->formatter->format($parent, $settings, false, 'ancestor'),
                    'branches' => $this->buildAncestorBranches(
                        $parent,
                        $remaining - 1,
                        array_merge($person_path, [$parent->xref()]),
                        array_merge($family_path, [$family->xref()]),
                        $settings,
                        $stats
                    ),
                ];
            }

            if ($parents === []) {
                $stats['private_or_unavailable_skipped']++;
                continue;
            }

            $branches[] = [
                'family_xref' => $family->xref(),
                'parents'     => $parents,
            ];
        }

        return $branches;
    }

    /**
     * @param array<int,string> $person_path
     * @param array<int,string> $family_path
     * @param array<string,mixed> $stats
     * @param array<string,string> $settings
     *
     * @return array<int,array<string,mixed>>
     */
    private function buildDescendantFamilies(
        Individual $person,
        int $remaining,
        array $person_path,
        array $family_path,
        bool $include_spouses,
        array $settings,
        array &$stats,
        bool $render_primary
    ): array {
        if ($remaining <= 0) {
            return [];
        }

        $families = [];

        foreach ($person->spouseFamilies() as $family) {
            if (!$family instanceof Family) {
                $stats['private_or_unavailable_skipped']++;
                continue;
            }

            if (in_array($family->xref(), $family_path, true)) {
                $stats['loops_avoided']++;
                continue;
            }

            $this->recordFamily($family, $stats);

            $spouses = [];
            $spouse  = $family->spouse($person);

            if ($include_spouses && $spouse instanceof Individual) {
                $this->recordIndividual($spouse, $stats);
                $this->recordVisualCard($spouse->xref(), $stats);
                $spouses[] = $this->formatter->format($spouse, $settings, false, 'spouse');
            } elseif ($include_spouses) {
                $stats['private_or_unavailable_skipped']++;
            }

            $children         = [];
            $seen_child_xrefs = [];

            foreach ($family->children() as $child) {
                if (in_array($child->xref(), $person_path, true)) {
                    $stats['loops_avoided']++;
                    continue;
                }

                if (array_key_exists($child->xref(), $seen_child_xrefs)) {
                    $stats['duplicates_avoided']++;
                    continue;
                }

                $seen_child_xrefs[$child->xref()] = true;
                $this->recordIndividual($child, $stats);
                $this->recordVisualCard($child->xref(), $stats);

                $children[] = [
                    'person'   => $this->formatter->format($child, $settings, false, 'descendant'),
                    'families' => $this->buildDescendantFamilies(
                        $child,
                        $remaining - 1,
                        array_merge($person_path, [$child->xref()]),
                        array_merge($family_path, [$family->xref()]),
                        $include_spouses,
                        $settings,
                        $stats,
                        true
                    ),
                ];
            }

            if ($render_primary) {
                $this->recordVisualCard($person->xref(), $stats);
            }

            $families[] = [
                'family_xref' => $family->xref(),
                'primary'     => $render_primary ? $this->formatter->format($person, $settings, false, 'descendant') : null,
                'spouses'     => $spouses,
                'children'    => $children,
            ];
        }

        return $families;
    }

    /**
     * @param array<string,mixed> $stats
     */
    private function recordIndividual(Individual $individual, array &$stats): void
    {
        $stats['individuals_rendered'][$individual->xref()] = $individual->xref();
    }

    /**
     * @param array<string,mixed> $stats
     */
    private function recordFamily(Family $family, array &$stats): void
    {
        $stats['families_rendered'][$family->xref()] = $family->xref();
    }

    /**
     * @param array<string,mixed> $stats
     */
    private function recordVisualCard(string $xref, array &$stats): void
    {
        $stats['visual_card_xrefs'][] = $xref;
    }

    /**
     * @param array<int,array<string,mixed>> $families
     */
    private function countFamilyUnits(array $families): int
    {
        $count = 0;

        foreach ($families as $family) {
            $count++;

            foreach ($family['children'] as $child) {
                $count += $this->countFamilyUnits($child['families']);
            }
        }

        return $count;
    }

    /**
     * @param array<int,array<string,mixed>> $branches
     */
    private function countAncestorFamilyUnits(array $branches): int
    {
        $count = 0;

        foreach ($branches as $branch) {
            $count++;

            foreach ($branch['parents'] as $parent_branch) {
                $count += $this->countAncestorFamilyUnits($parent_branch['branches']);
            }
        }

        return $count;
    }

    /**
     * @param array<int,array<string,mixed>> $families
     */
    private function countDescendantConnectors(array $families): int
    {
        $count = 0;

        foreach ($families as $family) {
            $count += count($family['spouses']);

            if ($family['children'] !== []) {
                $count += 1 + count($family['children']);
            }

            foreach ($family['children'] as $child) {
                $count += $this->countDescendantConnectors($child['families']);
            }
        }

        return $count;
    }

    /**
     * @param array<int,array<string,mixed>> $branches
     */
    private function countAncestorConnectors(array $branches): int
    {
        $count = 0;

        foreach ($branches as $branch) {
            $count += 1 + count($branch['parents']);

            foreach ($branch['parents'] as $parent_branch) {
                $count += $this->countAncestorConnectors($parent_branch['branches']);
            }
        }

        return $count;
    }
}
