<?php

declare(strict_types=1);

namespace EnhancedCharts\Renderer;

use Fisharebest\Webtrees\Auth;
use Fisharebest\Webtrees\Date;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;

use function array_filter;
use function array_values;
use function count;
use function e;
use function explode;
use function function_exists;
use function is_string;
use function mb_substr;
use function preg_match;
use function preg_quote;
use function preg_replace;
use function preg_split;
use function sprintf;
use function str_contains;
use function str_replace;
use function strip_tags;
use function strtolower;
use function trim;

final class PersonBoxFormatter
{
    private PersonActionMenuBuilder $action_menu_builder;

    public function __construct(PersonActionMenuBuilder|null $action_menu_builder = null)
    {
        $this->action_menu_builder = $action_menu_builder ?? new PersonActionMenuBuilder();
    }

    /**
     * @param array<string,string> $settings
     *
     * @return array<string,mixed>
     */
    public function format(Individual $individual, array $settings, bool $is_root = false, string $context = 'person'): array
    {
        $mode        = 'standard';
        $photo_html  = $this->photoHtml($individual, $settings['photo_display'] ?? 'none');
        $detail_rows = [];

        $dates_html = $this->datesHtml(
            $individual,
            $settings['date_display'] ?? 'years_only',
            $settings['short_date_separator'] ?? 'slash'
        );

        if ($dates_html !== '') {
            $detail_rows[] = $dates_html;
        }

        return [
            'xref'              => $individual->xref(),
            'url'               => $individual->url(),
            'tree_name'         => $individual->tree()->name(),
            'name'              => $this->formatName(
                $individual,
                $settings['name_display'] ?? 'full_name',
                $settings['nickname_display'] ?? 'webtrees_default'
            ),
            'mode'              => $mode,
            'is_root'           => $is_root,
            'sex'               => strtolower($individual->sex()),
            'background_category' => $this->backgroundCategory($individual),
            'photo_html'        => $photo_html,
            'detail_rows'       => $detail_rows,
            'can_show'          => $individual->canShow(),
            'action_menu_mode'  => $settings['show_person_actions'] ?? 'chart_menu',
            'action_menu_items' => $this->action_menu_builder->build($individual, $settings['show_person_actions'] ?? 'chart_menu'),
            'block_id'          => (int) ($settings['_block_id'] ?? 0),
        ];
    }

    /**
     * @param array<string,string> $settings
     */
    public function xrefVisibilityLabel(array $settings): string
    {
        return match ($settings['show_xref'] ?? 'never') {
            'always' => I18N::translate('Always'),
            'admins' => I18N::translate('Admins/managers only'),
            default  => I18N::translate('Never'),
        };
    }

    private function formatName(Individual $individual, string $name_display, string $nickname_display): string
    {
        $names = $individual->getAllNames();
        $name  = $names[$individual->getPrimaryName()] ?? null;

        if (!is_array($name)) {
            return NameText::fromHtml($individual->fullName());
        }

        $given   = trim((string) ($name['givn'] ?? ''));
        $surname = trim((string) ($name['surname'] ?? $name['surn'] ?? ''));

        return match ($name_display) {
            'given_surname'    => $this->joinNameParts([$given, $surname]),
            'preferred_surname' => $this->preferredNameWithSurname($name, $surname, $individual, $nickname_display),
            'initials_surname' => $this->joinNameParts([$this->initials($given), $surname]),
            'surname_first'    => $surname !== '' && $given !== '' ? $surname . ', ' . $given : $this->joinNameParts([$surname, $given]),
            default            => $nickname_display === 'quoted'
                ? $this->formatFullNameWithQuotedNickname($individual, $name)
                : NameText::fromHtml((string) ($name['full'] ?? $individual->fullName())),
        };
    }

    /**
     * @param array<string,mixed> $name
     */
    private function preferredNameWithSurname(array $name, string $surname, Individual $individual, string $nickname_display): string
    {
        $given     = trim((string) ($name['givn'] ?? ''));
        $preferred = $this->nicknameFromName($name, $individual);

        if ($preferred === '') {
            $preferred = $this->firstGivenName($given);
        } elseif ($nickname_display === 'quoted') {
            $preferred = $this->quotedNickname($preferred);
        }

        $display = $this->joinNameParts([$preferred, $surname]);

        return $display !== '' ? $display : NameText::fromHtml($individual->fullName());
    }

    /**
     * @param array<string,mixed> $name
     */
    private function formatFullNameWithQuotedNickname(Individual $individual, array $name): string
    {
        $display  = NameText::fromHtml((string) ($name['full'] ?? $individual->fullName()));
        $nickname = $this->nicknameFromName($name, $individual);

        if ($display === '' || $nickname === '') {
            return $display;
        }

        return $this->quoteNicknameInDisplay($display, $nickname);
    }

    private function cleanPreferredName(string $preferred): string
    {
        $preferred = trim($preferred);
        $preferred = trim(str_replace(['"', "'"], '', $preferred));

        return $preferred;
    }

    /**
     * @param array<string,mixed> $name
     */
    private function nicknameFromName(array $name, Individual $individual): string
    {
        foreach (['nick', 'nickname'] as $key) {
            $nickname = $name[$key] ?? null;

            if (is_string($nickname) && trim($nickname) !== '') {
                return $this->cleanPreferredName($nickname);
            }
        }

        $display = NameText::fromHtml((string) ($name['full'] ?? ''));

        if ($display !== '' && preg_match('/"([^"]+)"/u', $display, $match) === 1) {
            return $this->cleanPreferredName($match[1]);
        }

        return $this->nicknameFromFact($individual);
    }

    private function nicknameFromFact(Individual $individual): string
    {
        $name_fact = $individual->facts(['NAME'])->get($individual->getPrimaryName());

        if ($name_fact !== null && preg_match('/\n2 NICK (.+)/', $name_fact->gedcom(), $match) === 1) {
            return $this->cleanPreferredName($match[1]);
        }

        $nickname_fact = $individual->facts(['NICK'])->first();

        if ($nickname_fact === null) {
            return '';
        }

        return $this->cleanPreferredName($nickname_fact->value());
    }

    private function quotedNickname(string $nickname): string
    {
        return '"' . $nickname . '"';
    }

    private function quoteNicknameInDisplay(string $display, string $nickname): string
    {
        $quoted_nickname = $this->quotedNickname($nickname);

        if (str_contains($display, $quoted_nickname)) {
            return $display;
        }

        $pattern = '/(?<!["\'])' . preg_quote($nickname, '/') . '(?!["\'])/u';
        $result  = preg_replace($pattern, $quoted_nickname, $display, 1, $count);

        return is_string($result) && $count > 0 ? $result : $display;
    }

    private function firstGivenName(string $given): string
    {
        if ($given === '') {
            return '';
        }

        $parts = preg_split('/\s+/', $given) ?: [];

        foreach ($parts as $part) {
            $part = trim($part);

            if ($part !== '') {
                return $part;
            }
        }

        return '';
    }

    private function initials(string $given): string
    {
        if ($given === '') {
            return '';
        }

        $parts    = preg_split('/\s+/', $given) ?: [];
        $initials = [];

        foreach ($parts as $part) {
            $part = trim($part);

            if ($part === '') {
                continue;
            }

            $initials[] = function_exists('mb_substr') ? mb_substr($part, 0, 1) . '.' : substr($part, 0, 1) . '.';
        }

        return implode(' ', $initials);
    }

    private function joinNameParts(array $parts): string
    {
        return implode(' ', array_values(array_filter($parts, static fn (string $part): bool => $part !== '')));
    }

    private function shouldShowXref(Individual $individual, string $show_xref): bool
    {
        return match ($show_xref) {
            'always' => true,
            'admins' => Auth::isAdmin() || Auth::isManager($individual->tree()),
            default  => false,
        };
    }

    private function photoHtml(Individual $individual, string $photo_display): string
    {
        if ($photo_display === 'thumbnail_with_placeholders') {
            return $individual->displayImage(72, 72, 'crop', [
                'class' => 'ec-person-photo',
                'alt'   => NameText::fromHtml($individual->fullName()),
            ]);
        }

        if ($photo_display !== 'thumbnail' || $individual->findHighlightedMediaFile() === null) {
            return '';
        }

        return $individual->displayImage(72, 72, 'crop', [
            'class' => 'ec-person-photo',
            'alt'   => NameText::fromHtml($individual->fullName()),
        ]);
    }

    private function datesHtml(Individual $individual, string $date_display, string $short_date_separator): string
    {
        return match ($date_display) {
            'none'           => '',
            'short_dates'    => $this->shortDatesHtml($individual, $short_date_separator),
            'full_dates'     => $this->fullDatesHtml($individual),
            'lifespan_range' => $individual->lifespan(),
            default          => e($this->yearRange($individual)),
        };
    }

    private function fullDatesHtml(Individual $individual): string
    {
        $rows  = [];
        $birth = $individual->getBirthDate();
        $death = $individual->getDeathDate();

        if ($birth->display() !== '') {
            $rows[] = sprintf('%s: %s', e(I18N::translate('Born')), $birth->display());
        }

        if ($death->display() !== '') {
            $rows[] = sprintf('%s: %s', e(I18N::translate('Died')), $death->display());
        }

        return implode('<br>', $rows);
    }

    private function shortDatesHtml(Individual $individual, string $short_date_separator): string
    {
        $rows  = [];
        $birth = $individual->getBirthDate();
        $death = $individual->getDeathDate();

        $birth_display = $this->shortDateValue($birth, $short_date_separator);
        $death_display = $this->shortDateValue($death, $short_date_separator);

        if ($birth_display !== '') {
            $rows[] = sprintf('%s: %s', e(I18N::translate('Born')), e($birth_display));
        }

        if ($death_display !== '') {
            $rows[] = sprintf('%s: %s', e(I18N::translate('Died')), e($death_display));
        }

        return implode('<br>', $rows);
    }

    private function shortDateValue(Date $date, string $short_date_separator): string
    {
        if ($date->display() === '') {
            return '';
        }

        $minimum_date = $date->minimumDate();

        if ($minimum_date->year > 0 && $minimum_date->month > 0 && $minimum_date->day > 0) {
            $separator = $short_date_separator === 'hyphen' ? '-' : '/';

            return sprintf('%02d%s%02d%s%04d', $minimum_date->day, $separator, $minimum_date->month, $separator, $minimum_date->year);
        }

        return strip_tags($date->display());
    }

    private function yearRange(Individual $individual): string
    {
        $birth_year = $this->yearFromDate($individual->getBirthDate());
        $death_year = $this->yearFromDate($individual->getDeathDate());

        if ($birth_year === '' && $death_year === '') {
            return '';
        }

        if ($birth_year !== '' && $death_year !== '') {
            return $birth_year . '-' . $death_year;
        }

        if ($birth_year !== '') {
            return $birth_year . '-';
        }

        return '-' . $death_year;
    }

    private function yearFromDate(Date $date): string
    {
        $year = $date->minimumDate()->year;

        return $year > 0 ? (string) $year : '';
    }

    private function backgroundCategory(Individual $individual): string
    {
        return match (strtolower($individual->sex())) {
            'm'     => 'male',
            'f'     => 'female',
            default => 'unknown',
        };
    }
}
