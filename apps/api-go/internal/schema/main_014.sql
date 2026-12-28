-- Preserve registration policy on upgrade. New catalog currencies start without wallets.
ALTER TABLE currencies ADD COLUMN auto_create_wallets boolean NOT NULL DEFAULT false;
UPDATE currencies SET auto_create_wallets=true WHERE is_enabled;
