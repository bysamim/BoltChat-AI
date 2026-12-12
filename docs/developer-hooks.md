# Developer hooks

Filters
* `boltchat_register_providers( array $providers )` add an AI provider implementing `AIProviderInterface`.
* `boltchat_is_post_indexable( bool $ok, WP_Post $post )` include or exclude posts.
* `boltchat_post_extra_html( string $html, WP_Post $post )` append content before indexing (used for WooCommerce price, SKU, categories).
* `boltchat_fetch_rendered_posts( bool $fetch, WP_Post $post )` return false to index `the_content` instead of fetching the rendered page.
* `boltchat_retriever( RetrieverInterface $retriever )` swap retrieval (e.g. vector search later).
* `boltchat_prompt_context( array $chunks, string $message )` adjust the chunks sent to the model.
* `boltchat_before_send_to_provider( ChatRequest $request )` last look at the request.
* `boltchat_answer( array $parsed, string $message )` adjust the parsed answer.
* `boltchat_widget_config( array $config )` adjust the public widget config.

Actions
* `boltchat_loaded( Plugin $plugin )`
* `boltchat_message_answered( int $conversation_id, int $assistant_message_id, array $answer )`
* `boltchat_source_indexed( int $source_id, int $chunks_stored )`

REST namespace: `boltchat/v1`.
