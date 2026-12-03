<?php

namespace Drupal\Tests\xmlsitemap_extend\Kernel;

use Drupal\KernelTests\Core\Entity\EntityKernelTestBase;
use Drupal\node\NodeInterface;
use Drupal\Tests\xmlsitemap_extend\Traits\XmlSitemapExtendTestTrait;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests that repository items with the "Page" model leave the sitemap.
 *
 * @group xmlsitemap_extend
 */
#[RunTestsInSeparateProcesses]
class XmlSitemapLinkAlterTest extends EntityKernelTestBase {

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
   * The sitemap link storage.
   *
   * @var \Drupal\xmlsitemap\XmlSitemapLinkStorageInterface
   */
  protected $linkStorage;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('node');
    $this->installEntitySchema('taxonomy_term');
    $this->installSchema('node', ['node_access']);
    $this->installSchema('xmlsitemap', ['xmlsitemap']);
    $this->installConfig(['user', 'node', 'taxonomy', 'xmlsitemap']);
    // Links are only visible if anonymous users can view the content.
    user_role_grant_permissions('anonymous', ['access content']);

    $this->linkStorage = $this->container->get('xmlsitemap.link_storage');
    $this->setUpRepository();
  }

  /**
   * A repository item whose model is "Page" is excluded.
   */
  public function testPageExcluded(): void {
    $page = $this->createItem('Page 1 of a book', ['Page']);
    $link = $this->linkStorage->load('node', $page->id());
    $this->assertSame(0, (int) $link['status']);
    $this->assertSame(0, (int) $link['access']);
    $this->assertNotInSitemap($page);
  }

  /**
   * Other repository items and other content types are included.
   */
  public function testOthersIncluded(): void {
    $this->assertInSitemap($this->createItem('A photo', ['Image']));
    $this->assertInSitemap($this->createItem('A book', ['Paged Content']));
    $this->assertInSitemap($this->createItem('A collection', ['Collection']));
    $this->assertInSitemap($this->createItem('No model'));
    $this->assertInSitemap($this->createItem('About us', [], 'page'));
  }

  /**
   * Only the first model counts.
   */
  public function testFirstModel(): void {
    $this->assertNotInSitemap($this->createItem('Page first', ['Page', 'Image']));
    $this->assertInSitemap($this->createItem('Image first', ['Image', 'Page']));
  }

  /**
   * The sitemap follows changes of the model.
   *
   * Each change is saved from a freshly loaded node, as a separate request
   * does (Islandora Workbench, REST, JSON:API, drush, bulk actions).
   */
  public function testModelChanged(): void {
    $item = $this->createItem('An item', ['Image']);
    $this->assertInSitemap($item);

    $this->update($item, ['field_model' => $this->modelValues(['Page'])]);
    $this->assertNotInSitemap($item);

    $this->update($item, ['field_model' => $this->modelValues(['Image'])]);
    $this->assertInSitemap($item);

    $this->update($item, ['field_model' => $this->modelValues(['Page'])]);
    $this->assertNotInSitemap($item);

    $this->update($item, ['field_model' => []]);
    $this->assertInSitemap($item);
  }

  /**
   * The sitemap follows changes of the model saved with the same object.
   */
  public function testModelChangedSameObject(): void {
    $item = $this->createItem('An item', ['Page']);
    $this->assertNotInSitemap($item);
    $item->set('field_model', $this->modelValues(['Image']))->save();
    $this->assertInSitemap($item);
    $item->set('field_model', $this->modelValues(['Page']))->save();
    $this->assertNotInSitemap($item);
  }

  /**
   * A page whose model term was deleted is included once it is saved.
   */
  public function testDeletedModel(): void {
    $item = $this->createItem('An item', ['Page']);
    $this->assertNotInSitemap($item);

    $this->model('Page')->delete();
    $this->update($item, []);
    $this->assertInSitemap($item);
  }

  /**
   * Unpublished items stay out, whatever their model.
   */
  public function testUnpublished(): void {
    $item = $this->createItem('Draft', ['Image']);
    $this->update($item, ['status' => 0]);
    $this->assertNotInSitemap($item);
    $this->update($item, ['status' => 1]);
    $this->assertInSitemap($item);

    $page = $this->createItem('Draft page', ['Page']);
    $this->update($page, ['status' => 0]);
    $this->assertNotInSitemap($page);
  }

  /**
   * Pages stay out when the content type's sitemap setting changes.
   *
   * XML sitemap then updates the status of every link of the content type
   * directly in the database, without the alter hook.
   */
  public function testBundleSettingsChanged(): void {
    $page = $this->createItem('A page', ['Page']);
    $image = $this->createItem('A photo', ['Image']);

    $this->setBundleStatus('islandora_object', 0);
    $this->assertNotInSitemap($page);
    $this->assertNotInSitemap($image);

    $this->setBundleStatus('islandora_object', 1);
    $this->assertNotInSitemap($page);
    $this->assertInSitemap($image);
  }

  /**
   * Inclusion set by hand on an item is kept; pages stay out regardless.
   */
  public function testOverrides(): void {
    // An editor excludes an image by hand.
    $image = $this->createItem('A photo', ['Image']);
    $this->update($image, [], ['status' => 0, 'status_override' => 1]);
    $this->assertNotInSitemap($image);
    $this->update($image, ['title' => 'A photo, renamed']);
    $this->assertNotInSitemap($image);

    // An editor includes a page by hand.
    $page = $this->createItem('A page', ['Page']);
    $this->update($page, [], ['status' => 1, 'status_override' => 1]);
    $this->assertNotInSitemap($page);
  }

  /**
   * Other links are left alone.
   */
  public function testOtherLinks(): void {
    $page = $this->createItem('A page', ['Page']);
    $this->linkStorage->save([
      'type' => 'custom',
      'id' => $page->id(),
      'subtype' => '',
      'loc' => '/about',
    ]);
    $link = $this->linkStorage->load('custom', $page->id());
    $this->assertSame(1, (int) $link['status']);
    $this->assertSame(1, (int) $link['access']);

    // A node link whose node doesn't exist (anymore).
    $this->linkStorage->save([
      'type' => 'node',
      'id' => '999',
      'subtype' => 'islandora_object',
      'loc' => '/node/999',
    ]);
    $link = $this->linkStorage->load('node', '999');
    $this->assertSame(1, (int) $link['status']);
    $this->assertSame(1, (int) $link['access']);
  }

  /**
   * Asserts that a node is in the sitemap.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node.
   */
  protected function assertInSitemap(NodeInterface $node): void {
    $link = $this->linkStorage->load('node', $node->id());
    $this->assertNotEmpty($link, "{$node->label()} has a sitemap link.");
    $this->assertTrue($link['status'] && $link['access'], sprintf(
      '%s is in the sitemap (status %d, access %d).',
      $node->label(),
      $link['status'],
      $link['access'],
    ));
  }

  /**
   * Asserts that a node is not in the sitemap.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node.
   */
  protected function assertNotInSitemap(NodeInterface $node): void {
    $link = $this->linkStorage->load('node', $node->id());
    $this->assertNotEmpty($link, "{$node->label()} has a sitemap link.");
    $this->assertFalse($link['status'] && $link['access'], sprintf(
      '%s is not in the sitemap (status %d, access %d).',
      $node->label(),
      $link['status'],
      $link['access'],
    ));
  }

  /**
   * Changes a node as a separate request would.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node.
   * @param array $values
   *   The field values to set.
   * @param array $sitemap
   *   Sitemap settings of the node, as the node form's "XML Sitemap"
   *   section sets them.
   */
  protected function update(NodeInterface $node, array $values, array $sitemap = []): void {
    $entity_type_manager = $this->container->get('entity_type.manager');
    $storage = $entity_type_manager->getStorage('node');
    $storage->resetCache([$node->id()]);
    $entity_type_manager->getAccessControlHandler('node')->resetCache();
    $fresh = $storage->load($node->id());
    foreach ($values as $name => $value) {
      $fresh->set($name, $value);
    }
    if ($sitemap) {
      $fresh->xmlsitemap = $sitemap;
    }
    $fresh->save();
  }

}
