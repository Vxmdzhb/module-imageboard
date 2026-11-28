-- board_post.verified was meant for a "verified account" badge that was never
-- built. A post made under an account already shows it: its name links to the
-- account's profile, which an anonymous poster cannot fake. The column is
-- dropped. Re-running is harmless.
ALTER TABLE `board_post` DROP COLUMN IF EXISTS `verified`;
