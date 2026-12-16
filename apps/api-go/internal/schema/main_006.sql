CREATE TABLE casino_availability (
 singleton boolean PRIMARY KEY DEFAULT true CHECK (singleton),
 mode text NOT NULL CHECK (mode IN ('open','draining','closed'))
);
INSERT INTO casino_availability(mode) VALUES ('open');
