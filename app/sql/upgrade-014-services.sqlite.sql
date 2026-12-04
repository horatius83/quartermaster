-- Adds the Service category. Stores stock services like anything else and players put them in their carts, but once
-- the DM approves, a service is paid for and recorded in the pack history without going into the pack.
-- The app runs this itself. By hand: sqlite3 storage/quartermaster.sqlite < app/sql/upgrade-014-services.sqlite.sql   (run once)

INSERT OR IGNORE INTO categories (name, slug, sort_order) VALUES ('Service', 'service', 9);
-- A database that already had a category called Service keeps it, with the slug the app looks for (and checks for, to
-- know this ran).
UPDATE categories SET slug = 'service' WHERE name = 'Service';
