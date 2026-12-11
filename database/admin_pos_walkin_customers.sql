-- Allow customer records created from the admin POS to omit email.
ALTER TABLE `customers`
  MODIFY COLUMN `email` VARCHAR(150) DEFAULT NULL;
