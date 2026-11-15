<?php

declare(strict_types=1);

namespace Core\Shared\Infrastructure\Repositories;

/**
 * Shared base for module read adapters that talk to `$wpdb`.
 *
 * Extends {@see AbstractWpRepository} for the handle and identifier quoting, so a
 * read adapter shares the connection layer without inheriting a single method that
 * can modify a row — the boundary that keeps the CQRS port split enforceable by
 * inheritance rather than by discipline alone.
 *
 * Deliberately minimal: it adds no helper until two or more read adapters need the
 * same one. A helper that only one module uses belongs in that module's adapter,
 * where it cannot become a second, competing vocabulary for reading.
 *
 * Infrastructure only; entities are mapped by each module's own mapper.
 */
abstract class BaseReadRepository extends AbstractWpRepository
{
}
