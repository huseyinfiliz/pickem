<?php

namespace HuseyinFiliz\Pickem\Api\Controller;

use Flarum\Api\JsonApi;
use Flarum\Http\RequestUtil;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Proxies legacy public filter routes to their native JSON:API resource index endpoints.
 */
class ResourceIndexProxyController implements RequestHandlerInterface
{
    /**
     * @param class-string<\Flarum\Api\Resource\AbstractResource> $resourceClass
     */
    public function __construct(
        protected JsonApi $api,
        protected string $resourceClass
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if (! RequestUtil::isInternal($request)) {
            $this->api->validateQueryParameters($request);
        }

        return $this->api
            ->forResource($this->resourceClass)
            ->forEndpoint('index')
            ->handle($request);
    }
}
