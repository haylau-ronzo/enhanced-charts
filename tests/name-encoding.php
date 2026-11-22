<?php

declare(strict_types=1);

// Run: php tests/name-encoding.php /path/to/webtrees
// Uses the real webtrees name parser and e(); no database or stored records.
$webtrees = $argv[1] ?? dirname(__DIR__, 2) . '/webtrees';
require $webtrees . '/vendor/autoload.php';
require __DIR__ . '/../src/Renderer/NameText.php';
require __DIR__ . '/../src/Renderer/PersonActionMenuBuilder.php';
require __DIR__ . '/../src/Renderer/PersonBoxFormatter.php';
require __DIR__ . '/../src/Renderer/EnhancedHourglassRenderer.php';
require __DIR__ . '/../src/Renderer/WebtreesHourglassLayoutRenderer.php';
require __DIR__ . '/../src/EnhancedChartsModule.php';

use EnhancedCharts\EnhancedChartsModule;
use EnhancedCharts\Renderer\EnhancedHourglassRenderer;
use EnhancedCharts\Renderer\NameText;
use EnhancedCharts\Renderer\PersonBoxFormatter;
use EnhancedCharts\Renderer\WebtreesHourglassLayoutRenderer;
use Fisharebest\Webtrees\Family;
use Fisharebest\Webtrees\Html;
use Fisharebest\Webtrees\I18N;
use Fisharebest\Webtrees\Individual;
use Fisharebest\Webtrees\Tree;
use Illuminate\Support\Collection;

I18N::init('en-US', true);

class EncodingIndividual extends Individual
{
    public array $parentFamilies = [];
    public array $partnerFamilies = [];

    public function __construct(string $xref, string $given, string $surname, ?string $nickname = null)
    {
        $this->xref = $xref;
        $this->tree = new Tree(1, 'test', 'Test', '', '', true, false, null, null);
        $this->addName('NAME', $given . ' /' . $surname . '/', "1 NAME\n2 GIVN " . $given . "\n2 SURN " . $surname);
        if ($nickname !== null) {
            $this->getAllNames[0]['nick'] = $nickname;
        }
    }

    public function getPrimaryName(): int { return 0; }
    public function canShowName(?int $access_level = null): bool { return true; }
    public function canShow(?int $access_level = null): bool { return true; }
    public function url(): string { return '/individual/' . $this->xref; }
    public function sex(): string { return 'U'; }
    public function childFamilies(?int $access_level = null): Collection { return new Collection($this->parentFamilies); }
    public function spouseFamilies(?int $access_level = null): Collection { return new Collection($this->partnerFamilies); }
    public function facts(array $filter = [], bool $sort = false, ?int $access_level = null, bool $ignore_deleted = false): Collection { return new Collection(); }
    public function displayImage(int $width, int $height, string $fit, array $attributes): string
    {
        return '<img ' . Html::attributes($attributes) . '>';
    }
}

class EncodingFamily extends Family
{
    public function __construct(string $xref, private Individual $father, private Individual $mother, private array $kids)
    {
        $this->xref = $xref;
    }

    public function husband(?int $access_level = null): ?Individual { return $this->father; }
    public function wife(?int $access_level = null): ?Individual { return $this->mother; }
    public function spouse(Individual $person, ?int $access_level = null): ?Individual { return $person === $this->father ? $this->mother : $this->father; }
    public function spouses(?int $access_level = null): Collection { return new Collection([$this->father, $this->mother]); }
    public function children(?int $access_level = null): Collection { return new Collection($this->kids); }
}

$checks = 0;
function same(mixed $expected, mixed $actual, string $context): void
{
    global $checks;
    ++$checks;
    if ($expected !== $actual) {
        throw new RuntimeException($context . ': expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function document(string $html): DOMXPath
{
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NOERROR | LIBXML_NOWARNING);
    return new DOMXPath($dom);
}

function cardHtml(array $card): string
{
    ob_start();
    require __DIR__ . '/../resources/views/enhanced-hourglass-configurable-person-box.phtml';
    return ob_get_clean();
}

$formatter = new PersonBoxFormatter();
$settings = ['date_display' => 'none', 'show_person_actions' => 'none', 'photo_display' => 'thumbnail_with_placeholders'];
$cases = [
    ['', "d'ABLON"],
    ['', "O'Brien"],
    ['', 'Smith & Jones'],
    ['Anne "Annie"', 'Taylor'],
    ['José', 'García'],
    ['', 'Müller'],
    // A closing-tag slash is GEDCOM NAME syntax, so exercise complete tags below.
    ['', '<script>alert(1)'],
    ['', '<img src=x onerror=alert(1)>'],
    ['', 'Literal &#039; &amp; &lt;script&gt; &copy;'],
];

foreach ($cases as [$given, $surname]) {
    $person = new EncodingIndividual('I1', $given, $surname);
    $expected = trim($given . ' ' . $surname);
    // A blank given name gets the standard webtrees unknown-name placeholder.
    $fullExpected = $given === '' ? '… ' . $surname : $expected;
    $names = $person->getAllNames();
    same($surname, $names[0]['surname'], 'webtrees surname is raw');
    same($fullExpected, NameText::fromHtml($person->fullName()), 'full name conversion');

    foreach (['full_name', 'given_surname', 'preferred_surname', 'initials_surname', 'surname_first'] as $mode) {
        $card = $formatter->format($person, $settings + ['name_display' => $mode]);
        if ($mode === 'full_name') {
            same($fullExpected, $card['name'], 'full-name card');
        } elseif ($given === '') {
            $structuredExpected = match ($mode) {
                'surname_first' => $surname . ', @P.N.',
                'initials_surname' => '@. ' . $surname,
                default => '@P.N. ' . $surname,
            };
            same($structuredExpected, $card['name'], 'raw surname in ' . $mode);
        }
        $html = cardHtml($card);
        $xpath = document($html);
        same($card['name'], $xpath->evaluate('string(//div[contains(@class,"ec-configurable-name")]/a)'), $mode . ' visible label');
        same($fullExpected, $xpath->evaluate('string(//img/@alt)'), $mode . ' image alt');
        same(0, $xpath->query('//script|//*[@onerror]')->length, $mode . ' XSS');
    }

    $module = (new ReflectionClass(EnhancedChartsModule::class))->newInstanceWithoutConstructor();
    $heading = (new ReflectionMethod($module, 'resolveBlockHeading'))->invoke($module, ['chart_heading' => 'chart_name_and_root'], 'enhanced_hourglass', $person);
    same(e('Hourglass chart for ' . $fullExpected), $heading, 'root heading HTML');
    $title = $heading;
    $block = 'enhanced-charts';
    $content = '';
    $config_url = '';
    $id = 1;
    ob_start();
    require $webtrees . '/resources/views/modules/block-template.phtml';
    $headingDocument = document(ob_get_clean());
    same('Hourglass chart for ' . $fullExpected, trim($headingDocument->evaluate('string(//div[contains(@class,"card-header")])')), 'visible root heading');
    same(0, $headingDocument->query('//script|//*[@onerror]')->length, 'heading XSS');

    $root = new EncodingIndividual('R', 'Root', 'Taylor');
    $child = new EncodingIndividual('C', 'Child', 'Taylor');
    $partner = new EncodingIndividual('P', 'Partner', 'Taylor');
    $family = new EncodingFamily('F1', $root, $partner, [$child]);
    $nextFamily = new EncodingFamily('F2', $child, $partner, [$person]);
    $root->partnerFamilies = [$family];
    $child->partnerFamilies = [$nextFamily];
    $renderer = new WebtreesHourglassLayoutRenderer($formatter);
    $chartSettings = $settings + ['ancestor_generations' => '1', 'descendant_generations' => '1', 'include_spouses' => '1'];
    $collapsed = $renderer->render($root, $chartSettings);
    same([], $collapsed['root_families'][0]['children'][0]['children'], 'collapsed descendants');
    $expanded = $renderer->render($root, $chartSettings + ['_expanded_descendant_xrefs' => ['C']]);
    $card = $expanded['root_families'][0]['children'][0]['children'][0]['person'];
    same($fullExpected, $card['name'], 'expanded descendant name');
    same($fullExpected, document(cardHtml($card))->evaluate('string(//div[contains(@class,"ec-configurable-name")]/a)'), 'expanded HTML');
    $collapsedAgain = $renderer->render($root, $chartSettings);
    same([], $collapsedAgain['root_families'][0]['children'][0]['children'], 'collapse again');

    // Ancestors, spouse labels and the historical custom renderer share the conversion.
    $root->parentFamilies = [new EncodingFamily('F3', $person, $partner, [$root])];
    $root->partnerFamilies = [new EncodingFamily('F4', $root, $person, [])];
    $chart = $renderer->render($root, $chartSettings);
    same($fullExpected, $chart['parents']['husband']['name'], 'ancestor name');
    same($fullExpected, $chart['root_families'][0]['spouse_name'], 'family label name');
    $grandparent = new EncodingIndividual('G', $given, $surname);
    $person->parentFamilies = [new EncodingFamily('F5', $grandparent, $partner, [$person])];
    $collapsedParents = $renderer->render($root, $chartSettings);
    same(null, $collapsedParents['parents']['husband_parents'], 'collapsed ancestors');
    $expandedParents = $renderer->render($root, $chartSettings + ['_expanded_ancestor_xrefs' => ['I1']]);
    same($fullExpected, $expandedParents['parents']['husband_parents']['husband']['name'], 'expanded ancestor name');
    $legacy = (new EnhancedHourglassRenderer($formatter))->render($person, $settings);
    ob_start();
    $chart = $legacy;
    require __DIR__ . '/../resources/views/enhanced-hourglass.phtml';
    $xpath = document(ob_get_clean());
    same($fullExpected, $xpath->evaluate('string(//span[@class="ec-person-name"])'), 'legacy card label');
    same(0, $xpath->query('//script|//*[@onerror]')->length, 'legacy XSS');
}

$person = new EncodingIndividual('N', 'Anne Annie', "O'Brien", 'Annie');
same('Anne "Annie" O\'Brien', $formatter->format($person, $settings + ['nickname_display' => 'quoted'])['name'], 'quoted full nickname');
same('"Annie" O\'Brien', $formatter->format($person, $settings + ['name_display' => 'preferred_surname', 'nickname_display' => 'quoted'])['name'], 'quoted preferred nickname');
$person = new EncodingIndividual('N', 'Anne', 'Taylor', '<script>alert(1)</script>');
$card = $formatter->format($person, $settings + ['name_display' => 'preferred_surname']);
same('<script>alert(1)</script> Taylor', $card['name'], 'raw nickname preserved');
same(0, document(cardHtml($card))->query('//script')->length, 'nickname XSS');

$scriptName = '<script>alert("name")</script>';
same($scriptName, NameText::fromHtml('<span class="NAME">' . e($scriptName) . '</span>'), 'complete script tag stays text');
$card['name'] = NameText::fromHtml('<span class="NAME">' . e($scriptName) . '</span>');
same($scriptName, document(cardHtml($card))->evaluate('string(//div[contains(@class,"ec-configurable-name")]/a)'), 'complete script visible text');
same(0, document(cardHtml($card))->query('//script')->length, 'complete script XSS');

class FallbackIndividual extends EncodingIndividual
{
    public function getAllNames(): array { return []; }
    public function fullName(): string { return '<span>O&#039;Brien &amp; &lt;script&gt;</span>'; }
}
$fallback = $formatter->format(new FallbackIndividual('F', '', ''), $settings);
same("O'Brien & <script>", $fallback['name'], 'missing primary name fallback');
same(0, document(cardHtml($fallback))->query('//script')->length, 'fallback XSS');

echo "Passed $checks checks using webtrees " . Fisharebest\Webtrees\Webtrees::VERSION . ".\n";
