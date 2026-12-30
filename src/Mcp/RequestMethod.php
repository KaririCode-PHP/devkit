<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

/**
 * The methods of the Model Context Protocol this server answers.
 *
 * @internal
 */
enum RequestMethod: string
{
    case Initialize = 'initialize';
    case Ping = 'ping';
    case Discover = 'server/discover';
    case ListTools = 'tools/list';
    case CallTool = 'tools/call';
}
