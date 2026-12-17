-- SOWI Home Care, business settings, tax, service areas, reviews.
SET NAMES utf8mb4;

INSERT INTO settings (`key`, value) VALUES
('business.name',            '"SOWI Home Care LLC"'),
('business.legal_name',      '"SOWI Home Care LLC"'),
('business.license',         '"California Home Care Organization HCO# 014700268"'),
('business.tagline',         '"Compassionate care. In your home."'),
('business.phone',           '"+15103903861"'),
('business.email',           '"sowihomecare@gmail.com"'),
('business.address',         '"1900 Powell Street, Ste 600 & 700"'),
('business.city',            '"Emeryville"'),
('business.state',           '"CA"'),
('business.zip',             '"94608"'),
('business.counties',        '["Alameda","Contra Costa"]'),
('business.hours',           '"Mon to Fri 9:00 AM to 5:00 PM. Calls answered 24 hours."'),
('business.support_whatsapp','"+15103903861"'),
('business.admin_alert_whatsapp', '"+15103903861"'),
('business.admin_alert_email',    '"sowihomecare@gmail.com"'),
('business.instagram',       '"https://www.instagram.com/sowihomecarellc/"'),
('business.map_url',         '"https://www.google.com/maps/search/?api=1&query=1900+Powell+Street+Emeryville+CA+94608"'),
('pricing.min_hours',        '4'),
('pricing.deposit_percent',  '25'),
('pricing.travel_fee_cents', '0'),
('pricing.after_hours_multiplier', '1.15'),
('pricing.weekend_multiplier',     '1.10'),
('pricing.cancellation_hours',     '24'),
('commission.bps',           '250'),
('notifications.email',      'true'),
('notifications.whatsapp',   'true'),
('booking.lead_time_hours',  '24'),
('booking.max_horizon_days', '120'),
('stripe.mode',              '"test"'),
('stripe.demo_simulate',     'true'),
('store.currency',           '"USD"')
ON DUPLICATE KEY UPDATE value = VALUES(value);

INSERT INTO tax_rates (id, code, name, state, county, rate_bps, applies_to, is_exempt, effective_from) VALUES
(UUID(), 'CA-ALAMEDA-GOODS',  'Alameda County sales tax', 'CA', 'Alameda',      1025, 'goods',    0, '2026-01-01'),
(UUID(), 'CA-CONTRA-GOODS',   'Contra Costa County sales tax', 'CA', 'Contra Costa', 975, 'goods', 0, '2026-01-01'),
(UUID(), 'CA-HOMECARE-EXEMPT','California home care services', 'CA', NULL, 0, 'services', 1, '2026-01-01')
ON DUPLICATE KEY UPDATE name = VALUES(name), rate_bps = VALUES(rate_bps), is_exempt = VALUES(is_exempt);

INSERT INTO service_areas (id, county, state, cities, is_primary, travel_fee_cents, sort) VALUES
(UUID(), 'Alameda', 'CA',
 '["Emeryville","Oakland","Berkeley","Albany","Kensington","Alameda","Piedmont","San Leandro","Hayward","Castro Valley","San Lorenzo","Union City","Newark","Fremont","Pleasanton","Dublin","Livermore"]',
 1, 0, 1),
(UUID(), 'Contra Costa', 'CA',
 '["Richmond","El Cerrito","San Pablo","Pinole","Hercules","Rodeo","Crockett","El Sobrante","Concord","Pleasant Hill","Martinez","Walnut Creek","Lafayette","Moraga","Orinda","San Ramon","Danville","Alamo","Clayton","Antioch","Pittsburg","Oakley","Brentwood","Discovery Bay","Byron"]',
 1, 0, 2)
ON DUPLICATE KEY UPDATE cities = VALUES(cities), is_primary = VALUES(is_primary);

INSERT INTO reviews (id, author, rating, body, source, is_approved, created_at) VALUES
(UUID(), 'Lydia Rosas', 5, 'SOWI has been the best part of my care. The caregiver that I have now is Joseph and he is definitely the best part of my care. He knows how to deliver the best he has to the client.', 'google', 1, '2026-09-12 10:00:00'),
(UUID(), 'Serena K', 5, 'I have been a client of SOWI Home Care for 8 months now. David, Josephine, and their team of caretakers have provided my father, who has advanced Parkinson''s disease, with the utmost care and support. This company prioritizes their clients'' needs by learning about the client, listening to feedback, and bringing on any changes necessary. My family and I are grateful for their service.', 'google', 1, '2026-08-30 10:00:00'),
(UUID(), 'Sue Rubin', 5, 'David and Josephine are the best! They are kind, dependable, patient, knowledgeable, and trustworthy. I would highly recommend them and SOWI.', 'google', 1, '2026-08-18 10:00:00'),
(UUID(), 'Linda Enderlin', 5, 'We received great care for my father. Everyone was caring and considerate of our needs. I would definitely hire them again!', 'google', 1, '2026-07-22 10:00:00'),
(UUID(), 'Kimberly Gee', 5, 'David and his staff were so flexible and professional when it came to caring for my father. At the end of his life he was a very complex patient with a variety of needs and almost bedbound at times. SOWI Home Care had the skills and gave excellent care to my father. David and all the staff were incredibly responsive to any of my family''s needs.', 'google', 1, '2026-06-14 10:00:00')
ON DUPLICATE KEY UPDATE body = VALUES(body), is_approved = 1;
