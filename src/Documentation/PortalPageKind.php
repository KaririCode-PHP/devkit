<?php

declare(strict_types=1);

namespace KaririCode\Devkit\Documentation;

/**
 * What a page of the portal shows: an index of its component, a document by its role, or a declaration by its
 * API status.
 *
 * @internal
 */
enum PortalPageKind: string
{
    case Overview = 'overview';
    case Api = 'api';
    case Architecture = 'architecture';
    case Traceability = 'traceability';
    case Evidence = 'evidence';
    case Translation = 'translation';
    case Document = 'document';
    case Specification = 'specification';
    case Decision = 'decision';
    case ExplicitApi = 'api-explicit-api';
    case ApiCandidate = 'api-candidate';

    /** Whether the page shows a declaration, with the members that belong to its API. */
    public function isDeclaration(): bool
    {
        return \in_array($this, [self::ExplicitApi, self::ApiCandidate], true);
    }

    /** The kind of page for a source of this role, or null when the portal does not show such a source as a document. */
    public static function ofDocument(SourceRole $role): ?self
    {
        return match ($role) {
            SourceRole::Overview => self::Overview,
            SourceRole::Translation => self::Translation,
            SourceRole::Document => self::Document,
            SourceRole::Specification => self::Specification,
            SourceRole::Decision => self::Decision,
            default => null,
        };
    }

    /** The kind of page for a declaration of this status, or null when it is no API. */
    public static function ofDeclaration(ApiStatus $status): ?self
    {
        return match ($status) {
            ApiStatus::ExplicitApi => self::ExplicitApi,
            ApiStatus::Candidate => self::ApiCandidate,
            default => null,
        };
    }
}
