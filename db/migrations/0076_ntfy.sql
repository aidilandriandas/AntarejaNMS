-- Kanal notifikasi ntfy (push ke aplikasi HP, alarm keras untuk severity tinggi)
ALTER TABLE notify_channels DROP CONSTRAINT IF EXISTS notify_channels_type_check;
ALTER TABLE notify_channels ADD CONSTRAINT notify_channels_type_check CHECK (type IN ('telegram', 'email', 'webhook', 'ntfy'));
