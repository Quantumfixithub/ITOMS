<?php
namespace ITOMS;
/** A failed SQL statement. Carries the statement text (never the bound values) so the log shows exactly which query failed. */
class QueryException extends \RuntimeException {
    public function __construct(public readonly string $sql, \PDOException $previous) {
        parent::__construct('SQL error ' . ($previous->errorInfo[0] ?? '') . '/' . ($previous->errorInfo[1] ?? '') . ': ' . ($previous->errorInfo[2] ?? $previous->getMessage()), (int)$previous->getCode() ?: 0, $previous);
    }
}
