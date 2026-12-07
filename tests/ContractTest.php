<?php
// ==========================================================
// Tests :: Compute Contracts
// ==========================================================
//
// Exercises the plugin public behavior with disposable Kirby fixtures.
//
// ==========================================================

declare(strict_types=1);

namespace Zeimoto\Compute\Tests;

use Kirby\Cms\Page;
use Kirby\Toolkit\I18n;
use PHPUnit\Framework\Attributes\DataProvider;

final class ContractTest extends PluginTestCase
{
  public static function legalTemplates(): array
  {
    return [["legal"], ["policy"]];
  }

  #[DataProvider("legalTemplates")]
  public function testLegalMetadataIgnoresSavedOverrides(string $template): void
  {
    $this->app(site: ["content" => ["title" => "Site", "metadataDescription" => "Site description", "indexingStatus" => "true"]]);
    $page = new Page(["slug" => "legal", "template" => $template, "content" => [
      "title" => "Page title", "metadataTitle" => "Old override", "metadataDescription" => "Old description",
      "metadataCanonicalUrl" => "https://old.example", "schemaType" => "Article", "indexingStatus" => "true",
    ]]);
    $compute = compute($page);
    self::assertSame("Page title", $compute->title()->value());
    self::assertSame("Site description", $compute->description()->value());
    self::assertSame($page->url(), $compute->canonicalUrl());
    self::assertSame("WebPage", $compute->schemaType());
    self::assertSame("website", $compute->opengraphType());
    self::assertFalse($page->isIndexable());
  }

  public function testOrdinaryFallbacksRemainRawAndHomeIsFixed(): void
  {
    $app = $this->app(site: ["content" => ["title" => "Site", "metadataDescription" => "Site <description>"], "children" => [["slug" => "home", "template" => "home"]]]);
    $page = new Page(["slug" => "ordinary", "content" => ["title" => "A & B", "schemaType" => "Article"]]);
    self::assertSame("A & B", compute($page)->title()->value());
    self::assertSame("Site <description>", compute($page)->description()->value());
    self::assertSame("article", compute($page)->opengraphType());
    self::assertSame("HomePage", compute($app->site()->homePage())->schemaType());
    self::assertNull(compute($page)->opengraphImage());
    self::assertSame("Hello world", compute($page)->plainText(new \Kirby\Content\Field($page, "text", "<p>Hello</p><p>world</p>")));
  }

  public function testSocialMetadataIsEmptyWithoutTheSocialsPlugin(): void
  {
    $this->app(site: ["content" => ["title" => "Site"]]);
    $compute = compute(new Page(["slug" => "ordinary"]));
    self::assertSame([], $compute->sameAs());
    self::assertNull($compute->twitterHandle());
  }

  public function testLocaleTakesTheRegionFromTheConfiguredLocale(): void
  {
    $languages = [
      ["code" => "en", "default" => true, "url" => "http://localhost", "locale" => ["LC_ALL" => "en"]],
      ["code" => "pt", "url" => "http://localhost/pt", "locale" => ["LC_ALL" => "pt_BR.utf-8"]],
      ["code" => "ja", "url" => "http://localhost/ja", "locale" => "ja-JP"],
      ["code" => "de", "url" => "http://localhost/de", "locale" => "de"],
      ["code" => "sv", "url" => "http://localhost/sv", "locale" => "sv_SE@euro"],
    ];
    $app = $this->app(extra: ["languages" => $languages]);
    $expected = ["en" => "en_US", "pt" => "pt_BR", "ja" => "ja_JP", "de" => "de_DE", "sv" => "sv_SE"];
    foreach ($expected as $code => $locale) {
      $app->setCurrentLanguage($code);
      self::assertSame($locale, compute(new Page(["slug" => "ordinary"]))->locale(), $code);
    }
  }

  public function testSystemDescendantsCannotEnableIndexing(): void
  {
    $this->app(site: ["content" => ["indexingStatus" => "true"]]);
    $system = new Page(["slug" => "system", "template" => "system", "content" => [
      "indexingStatus" => "true", "indexingChildrenStatus" => "true",
    ]]);
    $child = new Page(["slug" => "child", "parent" => $system, "content" => [
      "indexingStatus" => "true", "indexingChildrenStatus" => "true",
    ]]);
    $grandchild = new Page(["slug" => "grandchild", "parent" => $child, "content" => ["indexingStatus" => "true"]]);

    self::assertFalse($system->isIndexable());
    self::assertFalse($child->isIndexable());
    self::assertFalse($grandchild->isIndexable());
    self::assertTrue((new Page(["slug" => "ordinary", "content" => ["indexingStatus" => "true"]]))->isIndexable());
  }

  public function testDeploymentDisablesIndexingForEveryDescendant(): void
  {
    $app = $this->app(options: ["zeimoto.compute.indexing" => false], site: ["content" => ["indexingStatus" => "true"]]);
    $parent = new Page(["slug" => "parent", "content" => ["indexingStatus" => "true", "indexingChildrenStatus" => "true"]]);
    $child = new Page(["slug" => "child", "parent" => $parent, "content" => ["indexingStatus" => "true", "indexingChildrenStatus" => "true"]]);
    $grandchild = new Page(["slug" => "grandchild", "parent" => $child, "content" => ["indexingStatus" => "true"]]);
    foreach ([$parent, $child, $grandchild] as $page) {
      self::assertFalse($page->isIndexable());
    }
    self::assertSame("Disabled", $app->site()->computedIndexingStatusLabel());
  }

  public function testIndexingStatusLabelUsesPanelTranslations(): void
  {
    $app = $this->app(site: ["content" => ["indexingStatus" => "true"]]);
    self::assertSame("Enabled", $app->site()->computedIndexingStatusLabel());

    $app->setCurrentTranslation("de");
    self::assertSame("Enabled", $app->site()->computedIndexingStatusLabel());

    $app = $this->app(options: ["zeimoto.compute.indexing" => false], site: ["content" => ["indexingStatus" => "true"]]);
    $app->setCurrentTranslation("de");
    self::assertSame("Disabled", $app->site()->computedIndexingStatusLabel());
    self::assertNotSame(I18n::translate("disabled", null, "de"), $app->site()->computedIndexingStatusLabel());
  }

  public function testMissingSiteIndexingDisablesOrdinaryPages(): void
  {
    $app = $this->app();
    self::assertFalse((new Page(["slug" => "page"]))->isIndexable());
    self::assertSame("Disabled", $app->site()->computedIndexingStatusLabel());
  }
}
