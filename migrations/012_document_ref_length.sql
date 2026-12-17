-- Document refs include the invoice and payment key; 24 chars truncated receipts
-- and statements, which made a second receipt collide with the first.
ALTER TABLE documents MODIFY ref VARCHAR(64) NOT NULL;
