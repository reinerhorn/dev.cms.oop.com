<?php
declare(strict_types=1);

namespace CMS\Core\Service;

use mysqli;

class NavigationOrderService
{
    private mysqli $db;

    public function __construct(mysqli $db)
    {
        $this->db = $db;
    }

    /**
     * Liefert den nächsten sort_order für einen Parent
     */
    public function getNextSortOrder(?string $parentId): int
    {
        $sql = "
            SELECT COALESCE(MAX(sort_order), -1) + 1 AS next_order
            FROM navigation
            WHERE parent_id ".($parentId === null ? "IS NULL" : "= ?");

        $stmt = $this->db->prepare($sql);

        if ($parentId !== null) {
            $stmt->bind_param('s', $parentId);
        }

        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();

        return (int) $result['next_order'];
    }

    /**
     * Normalisiert die sort_order-Werte für einen Parent (0..n ohne Lücken)
     * Wird nach Delete / Move verwendet
     */
    public function normalizeSortOrderForParent(?string $parentId): void
    {
        $sql = "
            SELECT nav_uuid
            FROM navigation
            WHERE parent_id ".($parentId === null ? "IS NULL" : "= ?")."
            ORDER BY sort_order ASC, nav_uuid ASC
        ";

        $stmt = $this->db->prepare($sql);

        if ($parentId !== null) {
            $stmt->bind_param('s', $parentId);
        }

        $stmt->execute();
        $result = $stmt->get_result();

        $order = 0;

        $update = $this->db->prepare(
            "UPDATE navigation SET sort_order = ? WHERE nav_uuid = ?"
        );

        while ($row = $result->fetch_assoc()) {
            $update->bind_param('is', $order, $row['nav_uuid']);
            $update->execute();
            $order++;
        }
    }

    /**
     * Verschiebt ein Navigation-Item zu einem anderen Parent
     * - hängt es beim neuen Parent ans Ende
     * - normalisiert den alten Parent
     */
    public function moveItem(string $navUuid, ?string $newParentId): void
    {
        $this->db->begin_transaction();

        try {
            // aktuellen Parent ermitteln
            $stmt = $this->db->prepare("
                SELECT parent_id
                FROM navigation
                WHERE nav_uuid = ?
            ");
            $stmt->bind_param('s', $navUuid);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();

            if (! $row) {
                throw new \RuntimeException('Navigation item not found: '.$navUuid);
            }

            $oldParentId = $row['parent_id'];

            // neuen sort_order für Ziel-Parent bestimmen
            $newSortOrder = $this->getNextSortOrder($newParentId);

            // Item verschieben
            $stmt = $this->db->prepare("
                UPDATE navigation
                SET parent_id = ?, sort_order = ?
                WHERE nav_uuid = ?
            ");
            $stmt->bind_param('sis', $newParentId, $newSortOrder, $navUuid);
            $stmt->execute();

            // alten Parent neu nummerieren
            $this->normalizeSortOrderForParent($oldParentId);

            $this->db->commit();

        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }
    /**
     * Verschiebt ein Navigation-Item eine Position nach oben
     * (innerhalb desselben parent_id-Blocks)
     */
    public function moveUp(string $navUuid): void
    {
        // aktuellen Eintrag laden
        $stmt = $this->db->prepare("
            SELECT parent_id, sort_order
            FROM navigation
            WHERE nav_uuid = ?
        ");
        $stmt->bind_param('s', $navUuid);
        $stmt->execute();
        $current = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (! $current) {
            return;
        }

        $parentId = $current['parent_id'];
        $sortOrder = (int) $current['sort_order'];

        if ($sortOrder === 0) {
            return; // bereits ganz oben
        }

        // Vorgänger ermitteln
        $stmt = $this->db->prepare("
            SELECT nav_uuid
            FROM navigation
            WHERE parent_id <=> ?
              AND sort_order = ?
            LIMIT 1
        ");
        $prevOrder = $sortOrder - 1;
        $stmt->bind_param('si', $parentId, $prevOrder);
        $stmt->execute();
        $prev = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (! $prev) {
            return;
        }

        // Swap innerhalb einer Transaktion
        $this->db->begin_transaction();

        try {
            // Vorgänger nach unten
            $stmt = $this->db->prepare("
                UPDATE navigation
                SET sort_order = ?
                WHERE nav_uuid = ?
            ");
            $stmt->bind_param('is', $sortOrder, $prev['nav_uuid']);
            $stmt->execute();
            $stmt->close();

            // Aktuellen nach oben
            $stmt = $this->db->prepare("
                UPDATE navigation
                SET sort_order = ?
                WHERE nav_uuid = ?
            ");
            $stmt->bind_param('is', $prevOrder, $navUuid);
            $stmt->execute();
            $stmt->close();

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }

    /**
     * Verschiebt ein Navigation-Item eine Position nach unten
     * (innerhalb desselben parent_id-Blocks)
     */
    public function moveDown(string $navUuid): void
    {
        // aktuellen Eintrag laden
        $stmt = $this->db->prepare("
            SELECT parent_id, sort_order
            FROM navigation
            WHERE nav_uuid = ?
        ");
        $stmt->bind_param('s', $navUuid);
        $stmt->execute();
        $current = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (! $current) {
            return;
        }

        $parentId = $current['parent_id'];
        $sortOrder = (int) $current['sort_order'];

        // Maximum sort_order für den gleichen parent_id ermitteln
        $stmt = $this->db->prepare("
            SELECT MAX(sort_order) AS max_order
            FROM navigation
            WHERE parent_id <=> ?
        ");
        $stmt->bind_param('s', $parentId);
        $stmt->execute();
        $maxResult = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $maxOrder = $maxResult ? (int) $maxResult['max_order'] : $sortOrder;

        if ($sortOrder >= $maxOrder) {
            return; // bereits ganz unten
        }

        // Nachfolger ermitteln
        $stmt = $this->db->prepare("
            SELECT nav_uuid
            FROM navigation
            WHERE parent_id <=> ?
              AND sort_order = ?
            LIMIT 1
        ");
        $nextOrder = $sortOrder + 1;
        $stmt->bind_param('si', $parentId, $nextOrder);
        $stmt->execute();
        $next = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (! $next) {
            return;
        }

        // Swap innerhalb einer Transaktion
        $this->db->begin_transaction();

        try {
            // Nachfolger nach oben
            $stmt = $this->db->prepare("
                UPDATE navigation
                SET sort_order = ?
                WHERE nav_uuid = ?
            ");
            $stmt->bind_param('is', $sortOrder, $next['nav_uuid']);
            $stmt->execute();
            $stmt->close();

            // Aktuellen nach unten
            $stmt = $this->db->prepare("
                UPDATE navigation
                SET sort_order = ?
                WHERE nav_uuid = ?
            ");
            $stmt->bind_param('is', $nextOrder, $navUuid);
            $stmt->execute();
            $stmt->close();

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }
    /**
     * Verschiebt ein Navigation-Item an eine exakte Position
     * innerhalb eines Parents (für Drag & Drop)
     */
    public function moveToPosition(
        string $navUuid,
        ?string $newParentId,
        int $newPosition
    ): void {
        $this->db->begin_transaction();

        try {
            $stmt = $this->db->prepare("
                SELECT parent_id
                FROM navigation
                WHERE nav_uuid = ?
                FOR UPDATE
            ");
            $stmt->bind_param('s', $navUuid);
            $stmt->execute();
            $current = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (! $current) {
                throw new \RuntimeException('Navigation item not found: '.$navUuid);
            }

            $oldParentId = $current['parent_id'];

            if ($newParentId !== null) {
                $stmt = $this->db->prepare("
                    SELECT nav_uuid FROM navigation WHERE nav_uuid = ? LIMIT 1
                ");
                $stmt->bind_param('s', $newParentId);
                $stmt->execute();
                $exists = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (! $exists) {
                    throw new \RuntimeException('Ziel-Elternelement nicht gefunden.');
                }

                $ancestorId = $newParentId;
                while ($ancestorId !== null) {
                    if ($ancestorId === $navUuid) {
                        throw new \RuntimeException(
                            'Ein Menüpunkt kann nicht in sich selbst oder einen eigenen Unterpunkt verschoben werden.'
                        );
                    }

                    $stmt = $this->db->prepare("
                        SELECT parent_id FROM navigation WHERE nav_uuid = ? LIMIT 1
                    ");
                    $stmt->bind_param('s', $ancestorId);
                    $stmt->execute();
                    $ancestor = $stmt->get_result()->fetch_assoc();
                    $stmt->close();

                    if (! $ancestor) {
                        break;
                    }
                    $ancestorId = $ancestor['parent_id'];
                }
            }

            $loadSiblings = function (?string $parentId): array {
                $stmt = $this->db->prepare("
                    SELECT nav_uuid
                    FROM navigation
                    WHERE parent_id <=> ?
                    ORDER BY sort_order ASC, nav_uuid ASC
                    FOR UPDATE
                ");
                $stmt->bind_param('s', $parentId);
                $stmt->execute();
                $result = $stmt->get_result();
                $items = [];

                while ($row = $result->fetch_assoc()) {
                    $items[] = $row['nav_uuid'];
                }

                $stmt->close();
                return $items;
            };

            $oldItems = $loadSiblings($oldParentId);

            if (! in_array($navUuid, $oldItems, true)) {
                throw new \RuntimeException('Menüpunkt in der bisherigen Ebene nicht gefunden.');
            }

            $targetItems = ($oldParentId === $newParentId)
                ? $oldItems
                : $loadSiblings($newParentId);

            $oldItems = array_values(array_filter(
                $oldItems,
                static fn (string $id): bool => $id !== $navUuid
            ));

            $targetItems = array_values(array_filter(
                $targetItems,
                static fn (string $id): bool => $id !== $navUuid
            ));

            $newPosition = max(0, min($newPosition, count($targetItems)));
            array_splice($targetItems, $newPosition, 0, [$navUuid]);

            // Betroffene Zeilen erhalten zuerst eindeutige temporäre Sortierwerte.
            $affectedItems = array_values(array_unique(array_merge($oldItems, $targetItems)));
            $tempUpdate = $this->db->prepare("
                UPDATE navigation SET sort_order = ? WHERE nav_uuid = ?
            ");

            $tempOrder = -1000000000;
            foreach ($affectedItems as $itemUuid) {
                $tempUpdate->bind_param('is', $tempOrder, $itemUuid);
                $tempUpdate->execute();
                $tempOrder++;
            }
            $tempUpdate->close();

            $stmt = $this->db->prepare("
                UPDATE navigation SET parent_id = ? WHERE nav_uuid = ?
            ");
            $stmt->bind_param('ss', $newParentId, $navUuid);
            $stmt->execute();
            $stmt->close();

            if ($oldParentId !== $newParentId) {
                $updateOld = $this->db->prepare("
                    UPDATE navigation SET sort_order = ? WHERE nav_uuid = ?
                ");
                foreach ($oldItems as $index => $itemUuid) {
                    $updateOld->bind_param('is', $index, $itemUuid);
                    $updateOld->execute();
                }
                $updateOld->close();
            }

            $updateTarget = $this->db->prepare("
                UPDATE navigation SET sort_order = ? WHERE nav_uuid = ?
            ");
            foreach ($targetItems as $index => $itemUuid) {
                $updateTarget->bind_param('is', $index, $itemUuid);
                $updateTarget->execute();
            }
            $updateTarget->close();

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }
}

