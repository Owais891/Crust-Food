-- Remove customer password hashes; customer accounts do not use passwords.
ALTER TABLE `customers`
  DROP COLUMN `password`;
