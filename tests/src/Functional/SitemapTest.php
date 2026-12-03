<?php

namespace Drupal\Tests\xmlsitemap_extend\Functional;

use Drupal\node\NodeInterface;
use Drupal\node\Entity\Node;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\Traits\Core\CronRunTrait;
use Drupal\Tests\xmlsitemap_extend\Traits\XmlSitemapExtendTestTrait;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests the generated /sitemap.xml.
 *
 * @group xmlsitemap_extend
 */
#[RunTestsInSeparateProcesses]
class SitemapTest extends BrowserTestBase {

  use CronRunTrait;
  use XmlSitemapExtendTestTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'node',
    'taxonomy',
    'xmlsitemap',
    'xmlsitemap_extend',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->setUpRepository();
  }

  /**
   * Pages are left out of the sitemap; other content is listed.
   */
  public function testSitemap(): void {
    $page = $this->createItem('Page 1', ['Page']);
    $image = $this->createItem('A photo', ['Image']);
    $book = $this->createItem('A book', ['Paged Content']);
    $basic = $this->createItem('About us', [], 'page');

    $this->regenerate();
    $this->drupalGet('sitemap.xml');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertInSitemapXml($image);
    $this->assertInSitemapXml($book);
    $this->assertInSitemapXml($basic);
    $this->assertNotInSitemapXml($page);

    // A page that becomes an image is listed, and the other way round (as
    // when Islandora Workbench updates the items).
    $this->setModel($page, 'Image');
    $this->setModel($book, 'Page');
    $this->regenerate();
    $this->drupalGet('sitemap.xml');
    $this->assertInSitemapXml($page);
    $this->assertNotInSitemapXml($book);
  }

  /**
   * Rebuilding the links from the admin page keeps pages out.
   */
  public function testRebuild(): void {
    $page = $this->createItem('Page 1', ['Page']);
    $image = $this->createItem('A photo', ['Image']);

    $this->drupalLogin($this->drupalCreateUser(['administer xmlsitemap']));
    $this->container->get('state')->set('xmlsitemap_rebuild_needed', TRUE);
    $this->drupalGet('admin/config/search/xmlsitemap/rebuild');
    $this->assertSession()->statusCodeEquals(200);
    $this->submitForm([], 'Save configuration');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('The sitemap links were rebuilt.');
    $this->drupalLogout();

    $this->regenerate();
    $this->drupalGet('sitemap.xml');
    $this->assertInSitemapXml($image);
    $this->assertNotInSitemapXml($page);
  }

  /**
   * Changes the model of a node loaded afresh, as another request would.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node.
   * @param string $model
   *   The name of the new model.
   */
  protected function setModel(NodeInterface $node, string $model): void {
    $this->container->get('entity_type.manager')
      ->getStorage('node')
      ->resetCache([$node->id()]);
    Node::load($node->id())
      ->set('field_model', $this->modelValues([$model]))
      ->save();
  }

  /**
   * Regenerates the sitemap files, as cron does.
   */
  protected function regenerate(): void {
    $state = $this->container->get('state');
    $state->set('xmlsitemap_regenerate_needed', TRUE);
    $state->set('xmlsitemap_generated_last', 0);
    $this->cronRun();
    $state->resetCache();
    $this->assertFalse($state->get('xmlsitemap_regenerate_needed'), 'The sitemap was regenerated.');
  }

  /**
   * Asserts that the sitemap lists a node.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node.
   */
  protected function assertInSitemapXml(NodeInterface $node): void {
    $this->assertSession()->responseContains('<loc>' . $node->toUrl('canonical', ['absolute' => TRUE])->toString() . '</loc>');
  }

  /**
   * Asserts that the sitemap doesn't list a node.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node.
   */
  protected function assertNotInSitemapXml(NodeInterface $node): void {
    $this->assertSession()->responseNotContains('<loc>' . $node->toUrl('canonical', ['absolute' => TRUE])->toString() . '</loc>');
  }

}
