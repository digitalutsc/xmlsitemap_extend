<?php

namespace Drupal\Tests\xmlsitemap_extend\Traits;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\taxonomy\TermInterface;

/**
 * Sets up repository items with a model, as on the Islandora sites.
 *
 * A "Repository Item" content type with field_model (a reference to the
 * Islandora Models vocabulary: Page, Image, Collection, ...) and a "Basic
 * page" content type without it, both included in the sitemap.
 */
trait XmlSitemapExtendTestTrait {

  /**
   * The model terms, keyed by name.
   *
   * @var \Drupal\taxonomy\TermInterface[]
   */
  protected $models = [];

  /**
   * Creates the content types, the models and the sitemap settings.
   */
  protected function setUpRepository(): void {
    NodeType::create([
      'type' => 'islandora_object',
      'name' => 'Repository Item',
    ])->save();
    NodeType::create(['type' => 'page', 'name' => 'Basic page'])->save();
    Vocabulary::create([
      'vid' => 'islandora_models',
      'name' => 'Islandora Models',
    ])->save();
    FieldStorageConfig::create([
      'field_name' => 'field_model',
      'entity_type' => 'node',
      'type' => 'entity_reference',
      'settings' => ['target_type' => 'taxonomy_term'],
      'cardinality' => -1,
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_model',
      'entity_type' => 'node',
      'bundle' => 'islandora_object',
      'label' => 'Model',
      'settings' => [
        'handler' => 'default:taxonomy_term',
        'handler_settings' => [
          'target_bundles' => ['islandora_models' => 'islandora_models'],
        ],
      ],
    ])->save();
    foreach (['Page', 'Image', 'Collection', 'Paged Content'] as $name) {
      $this->models[$name] = Term::create([
        'vid' => 'islandora_models',
        'name' => $name,
      ]);
      $this->models[$name]->save();
    }

    foreach (['islandora_object', 'page'] as $bundle) {
      $this->setBundleStatus($bundle, 1);
    }
  }

  /**
   * Includes or excludes a content type in the sitemap.
   *
   * @param string $bundle
   *   The content type.
   * @param int $status
   *   One to include it, zero to exclude it.
   */
  protected function setBundleStatus(string $bundle, int $status): void {
    xmlsitemap_link_bundle_settings_save('node', $bundle, [
      'status' => $status,
      'priority' => 0.5,
      'changefreq' => 0,
    ]);
  }

  /**
   * Creates a published node.
   *
   * @param string $title
   *   The title.
   * @param string[] $models
   *   The names of its models.
   * @param string $type
   *   The content type.
   *
   * @return \Drupal\node\NodeInterface
   *   The saved node.
   */
  protected function createItem(string $title, array $models = [], string $type = 'islandora_object'): NodeInterface {
    $values = ['type' => $type, 'title' => $title, 'status' => 1];
    if ($models) {
      $values['field_model'] = $this->modelValues($models);
    }
    $node = Node::create($values);
    $node->save();
    return $node;
  }

  /**
   * Builds field_model values.
   *
   * @param string[] $models
   *   Model names.
   *
   * @return array
   *   The field values.
   */
  protected function modelValues(array $models): array {
    return array_map(
      fn (string $name): array => ['target_id' => $this->model($name)->id()],
      $models,
    );
  }

  /**
   * Returns a model term.
   *
   * @param string $name
   *   The name.
   *
   * @return \Drupal\taxonomy\TermInterface
   *   The term.
   */
  protected function model(string $name): TermInterface {
    return $this->models[$name];
  }

}
