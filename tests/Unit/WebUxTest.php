<?php
declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * Drobnosti rozhraní (12/2026): „Upraveno“ u aktualit (app/ext/upravy_lib.php), stránka Nenalezeno s hledáním,
 * tlačítko Zobrazit heslo, ukazatel přečtení a tlačítko Nahoru (assets/app.js), hover u tlačítek a odkaz Přeskočit na obsah.
 */
final class WebUxTest extends TestCase
{
    private array $posts = [];

    protected function tearDown(): void
    {
        foreach ($this->posts as $id) {
            q('DELETE FROM posts WHERE id = ?', [$id]);
            q('DELETE FROM post_edits WHERE post_id = ?', [$id]);
        }
        $this->posts = [];
        post_edits_all(true);
        parent::tearDown();
    }

    private function post(string $published): array
    {
        q('INSERT INTO posts (title, body, visibility, pinned, published_at, author_id) VALUES (?,?,?,?,?,?)', ['Odečty vody', 'Text', 'public', 0, $published, null]);
        $id = $this->posts[] = (int) db()->lastInsertId();
        return one('SELECT * FROM posts WHERE id = ?', [$id]);
    }

    public function testEditAfterPublishingIsShown(): void
    {
        $p = $this->post(date('Y-m-d', strtotime('-5 day')));
        post_mark_edited($p, 'Odečty vody', "Text\r\n");
        $this->assertSame('', post_edited_at($p), 'uložení beze změny textu se nepočítá');
        post_mark_edited($p, 'Odečty vody – nový termín', 'Text');
        $this->assertSame(date('Y-m-d'), substr(post_edited_at($p), 0, 10));
        $html = post_edited_html($p);
        $this->assertStringContainsString('Upraveno', $html);
        $this->assertStringContainsString(cz_date(date('Y-m-d')), $html);
    }

    public function testEditsBeforePublishingOrSameDayAreNotShown(): void
    {
        $future = $this->post(date('Y-m-d', strtotime('+3 day')));
        post_mark_edited($future, 'Jiný název', 'Jiný text');
        $this->assertSame('', post_edited_at($future), 'naplánovaná aktualita ještě nebyla zveřejněná');
        $today = $this->post(date('Y-m-d'));
        post_mark_edited($today, 'Oprava překlepu', 'Text');
        $this->assertSame('', post_edited_at($today), 'úprava v den zveřejnění se neukazuje');
        $this->assertSame('', post_edited_html($today));
    }

    public function testPostViewsShowEditedDate(): void
    {
        foreach (['app/views/post.php', 'app/views/_postcard.php'] as $f) {
            $this->assertStringContainsString('post_edited_html(', (string) file_get_contents(dirname(__DIR__, 2) . '/' . $f), $f);
        }
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/app/routes_admin.php');
        $this->assertStringContainsString('post_mark_edited(', $src, 'úprava v administraci se zapisuje');
        $this->assertStringContainsString('DELETE FROM post_edits', $src, 'smazaná aktualita nenechá záznam');
        $this->assertStringContainsString('post_mark_edited(', (string) file_get_contents(dirname(__DIR__, 2) . '/app/ext/api_lib.php'), 'i úprava přes API');
    }

    public function testNotFoundSuggestsSearch(): void
    {
        $this->assertSame('vytah oprava', not_found_guess('/aktuality/vytah-oprava'));
        $this->assertSame('stanovy SVJ', not_found_guess('/stanovy%20SVJ'));
        $this->assertSame('', not_found_guess('/aktuality/12'), 'samé číslo nic nenavrhne');
        $this->assertSame('shromazdeni', not_found_guess('/napoveda/shromazdeni'));
        $GLOBALS['PATH'] = '/aktuality/vytah-oprava';
        ob_start();
        render('error', ['title' => 'Stránka nenalezena', 'message' => 'Tato stránka neexistuje.', 'notFound' => true, 'guess' => '<b>vytah</b>']);
        $html = (string) ob_get_clean();
        unset($GLOBALS['PATH']);
        $this->assertStringContainsString('action="' . url('/hledat') . '"', $html);
        $this->assertStringContainsString('value="&lt;b&gt;vytah&lt;/b&gt;"', $html, 'návrh je escapovaný');
        $this->assertStringContainsString(url('/kontakty'), $html);
    }

    public function testPasswordToggleBackToTopAndHover(): void
    {
        $root = dirname(__DIR__, 2);
        $js = (string) file_get_contents($root . '/assets/app.js');
        $css = (string) file_get_contents($root . '/assets/style.css');
        $this->assertStringContainsString("input[type=\"password\"]:not([data-no-reveal])", $js);
        $this->assertStringContainsString("'aria-pressed'", $js, 'stav tlačítka pro čtečky');
        $this->assertStringContainsString("input.type = 'password'", $js, 'před odesláním se heslo zase skryje');
        $this->assertStringContainsString('read-progress', $js);
        $this->assertStringContainsString("prefers-reduced-motion: reduce", $js, 'Nahoru bez animace, když ji uživatel nechce');
        foreach (['.pw-toggle:hover', '.to-top:hover', '.link:hover', '.link-danger:hover', '.th-sort:hover', '.btn:hover'] as $sel) {
            $this->assertStringContainsString($sel, $css, $sel);
        }
        $this->assertMatchesRegularExpression('~@media print \{ \.read-progress, \.to-top, \.pw-toggle~', $css, 'v tisku se nová tlačítka neukazují');
        $layout = (string) file_get_contents($root . '/app/views/layout.php');
        foreach (['data-pw-show', 'data-pw-hide', 'data-to-top'] as $attr) {
            $this->assertStringContainsString($attr, $layout, 'překlad textu ' . $attr);
        }
        foreach (['app/views/layout.php', 'app/views/platform/layout.php', 'app/views/platform/site_layout.php', 'app/views/partner/layout.php'] as $f) {
            $this->assertStringContainsString('<a class="skip" href="#obsah">', (string) file_get_contents($root . '/' . $f), 'Přeskočit na obsah: ' . $f);
        }
    }
}
