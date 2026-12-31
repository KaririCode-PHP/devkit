<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

/**
 * Names the methods of the Model Context Protocol that this server answers.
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
