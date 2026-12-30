<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Mcp;

/**
 * Names the reasons this server refuses a message for, by their codes in JSON-RPC 2.0 and in MCP.
 *
 * @internal
 */
enum ErrorCode: int
{
    case ParseError = -32700;
    case InvalidRequest = -32600;
    case MethodNotFound = -32601;
    case InvalidParams = -32602;
    case UnsupportedProtocolVersion = -32022;
}
