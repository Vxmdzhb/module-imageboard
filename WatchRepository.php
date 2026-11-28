<?php
declare(strict_types=1);

namespace AstrX\Imageboard;

use AstrX\Result\Result;
use PDO;
use PDOException;

/**
 * Watched threads (board_watch): a member follows a thread and the board list
 * says how many replies it has had since they last opened it. last_seen holds
 * the thread's reply_count at that visit.
 */
final class WatchRepository
{
    use ImageboardDbErrors;

    public function __construct(private readonly PDO $pdo) {}

    /** @return Result<bool> */
    public function watch(string $hexUserId, int $threadId, int $replyCount): Result
    {
        return $this->exec(
            'INSERT INTO board_watch (user_id, thread_id, last_seen) VALUES (UNHEX(:u), :t, :n)
             ON DUPLICATE KEY UPDATE last_seen = VALUES(last_seen)',
            [':u' => $hexUserId, ':t' => $threadId, ':n' => max(0, $replyCount)],
        );
    }

    /** @return Result<bool> */
    public function unwatch(string $hexUserId, int $threadId): Result
    {
        return $this->exec('DELETE FROM board_watch WHERE user_id = UNHEX(:u) AND thread_id = :t',
            [':u' => $hexUserId, ':t' => $threadId]);
    }

    /**
     * Mark the thread as read up to its current reply count, if it is watched.
     *
     * @return Result<bool>
     */
    public function seen(string $hexUserId, int $threadId, int $replyCount): Result
    {
        return $this->exec('UPDATE board_watch SET last_seen = :n WHERE user_id = UNHEX(:u) AND thread_id = :t',
            [':u' => $hexUserId, ':t' => $threadId, ':n' => max(0, $replyCount)]);
    }

    /** @return Result<bool> */
    public function isWatching(string $hexUserId, int $threadId): Result
    {
        try {
            $stmt = $this->pdo->prepare('SELECT 1 FROM board_watch WHERE user_id = UNHEX(:u) AND thread_id = :t');
            $stmt->execute([':u' => $hexUserId, ':t' => $threadId]);
            return Result::ok($stmt->fetchColumn() !== false);
        } catch (PDOException $e) {
            return $this->err($e);
        }
    }

    /**
     * A member's watched threads, those with new replies first: the board's
     * slug, the thread's subject and opening post number, and the replies
     * since the last visit.
     *
     * @return Result<list<array{thread_id:int, slug:string, subject:string, op_no:int, new_replies:int}>>
     */
    public function listFor(string $hexUserId): Result
    {
        try {
            $stmt = $this->pdo->prepare(
                'SELECT t.id AS thread_id, b.slug, t.subject, COALESCE(op.no, 0) AS op_no,
                        GREATEST(CAST(t.reply_count AS SIGNED) - CAST(w.last_seen AS SIGNED), 0) AS new_replies
                   FROM board_watch w
                   JOIN board_thread t ON t.id = w.thread_id
                   JOIN board b ON b.id = t.board_id
                   LEFT JOIN board_post op ON op.thread_id = t.id AND op.is_op = 1
                  WHERE w.user_id = UNHEX(:u)
                  ORDER BY new_replies > 0 DESC, t.bump_time DESC
                  LIMIT 200'
            );
            $stmt->execute([':u' => $hexUserId]);
            $rows = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $rows[] = [
                    'thread_id'   => is_numeric($row['thread_id'] ?? null) ? (int) $row['thread_id'] : 0,
                    'slug'        => is_string($row['slug'] ?? null) ? $row['slug'] : '',
                    'subject'     => is_string($row['subject'] ?? null) ? $row['subject'] : '',
                    'op_no'       => is_numeric($row['op_no'] ?? null) ? (int) $row['op_no'] : 0,
                    'new_replies' => is_numeric($row['new_replies'] ?? null) ? (int) $row['new_replies'] : 0,
                ];
            }
            return Result::ok($rows);
        } catch (PDOException $e) {
            return $this->err($e);
        }
    }

    /**
     * @param array<string, int|string> $params
     * @return Result<bool>
     */
    private function exec(string $sql, array $params): Result
    {
        try {
            $this->pdo->prepare($sql)->execute($params);
            return Result::ok(true);
        } catch (PDOException $e) {
            return $this->err($e);
        }
    }
}
