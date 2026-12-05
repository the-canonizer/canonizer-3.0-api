<?php

namespace App\Services\Search;

/**
 * The one definition of the search index. Used by ElasticSearch::ensureIndexExists()
 * and by the elasticsearch:import command, so both create the same mapping.
 */
final class ElasticIndexDefinition
{
    public const NAME = 'canonizer_elastic_search';

    /** Parameters for indices()->create(): index name, settings and mappings. */
    public static function create(): array
    {
        return [
            'index' => self::NAME,
            'body'  => [
                'settings' => [
                    'analysis' => [
                        'tokenizer' => [
                            'my_tokenizer' => ['type' => 'whitespace'],
                        ],
                        'char_filter' => [
                            'replace_special_chars' => [
                                'type'        => 'pattern_replace',
                                'pattern'     => '[^\\p{L}\\p{N}#@$\\(\\)]+',
                                'replacement' => ' ',
                            ],
                        ],
                        'analyzer' => [
                            'my_analyzer' => [
                                'type'        => 'custom',
                                'tokenizer'   => 'my_tokenizer',
                                'char_filter' => ['replace_special_chars'],
                                'filter'      => ['lowercase'],
                            ],
                        ],
                    ],
                ],
                'mappings' => [
                    'properties' => [
                        'id'         => ['type' => 'keyword'],
                        'is_live'    => ['type' => 'boolean'],
                        'is_archive' => ['type' => 'boolean'],
                        // keyword sub-field so the type.keyword aggregation in Search works
                        'type'       => [
                            'type'   => 'keyword',
                            'fields' => ['keyword' => ['type' => 'keyword']],
                        ],
                        'type_value' => [
                            'type'     => 'text',
                            'analyzer' => 'my_analyzer',
                            'fields'   => [
                                'keyword' => ['type' => 'keyword', 'ignore_above' => 256],
                            ],
                        ],
                        'record_id'       => ['type' => 'integer'],
                        'topic_num'       => ['type' => 'integer'],
                        'camp_num'        => ['type' => 'integer'],
                        'statement_num'   => ['type' => 'integer'],
                        'nick_name_id'    => ['type' => 'integer'],
                        'go_live_time'    => ['type' => 'long'],
                        'namespace'       => ['type' => 'keyword'],
                        'link'            => ['type' => 'keyword'],
                        'support_count'   => ['type' => 'double'],
                        'breadcrumb_data' => ['type' => 'text'],
                    ],
                ],
            ],
        ];
    }
}
