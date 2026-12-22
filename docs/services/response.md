# Services: Response

The [PHP HTTP response](https://github.com/bayfrontmedia/php-http-response) library is used to handle HTTP responses, 
and is added to the service container with alias `response`.

## Redirects

The `redirect` method sends the response and exits, so no code after it is executed.
The `bones.end` [event](events.md#events) is still executed, after the redirect has been sent.
