-- Optional username for sign-in (email stays required: it is the recovery identity).
-- Usernames are 3-40 characters of A-Z a-z 0-9 . _ - , never contain @, and are stored lowercase.
ALTER TABLE users
  ADD COLUMN username VARCHAR(40) NULL AFTER email,
  ADD UNIQUE KEY uq_users_username (username);
