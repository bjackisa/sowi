-- Documents are rendered and stored on lic.jackisa.com. The local row keeps
-- the hub id and public URL, plus the structured payload for re-sending.
ALTER TABLE documents
  ADD COLUMN payload_json MEDIUMTEXT DEFAULT NULL AFTER pdf_base64,
  ADD COLUMN hub_id VARCHAR(64) DEFAULT NULL AFTER payload_json,
  ADD COLUMN hub_url VARCHAR(255) DEFAULT NULL AFTER hub_id;
