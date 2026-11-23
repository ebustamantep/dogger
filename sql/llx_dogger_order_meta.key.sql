-- Copyright (C) 2026 Edgar Bustamante <ebustamantep@gmail.com>

ALTER TABLE llx_dogger_order_meta ADD UNIQUE INDEX uk_dogger_order_meta_facture (entity, fk_facture);
ALTER TABLE llx_dogger_order_meta ADD INDEX idx_dogger_order_meta_channel (entity, channel_code);
