-- Build step 6b: skills for the technique and style lessons.
-- Lead technique gets muting, picking and trills; the Musical styles pillar gets one skill per style track.
-- Safe to run twice: an existing code keeps its id (so progress is kept) and only has its name refreshed.
INSERT INTO skills (pillar_id, kind, code, name, sort_order) VALUES
 -- Lead technique (pillar 2, soloing)
 (2, 'technique', 'tech-trills',            'Trills', 370),
 (2, 'technique', 'tech-muting',            'String muting (palm and fretting hand)', 380),
 (2, 'technique', 'tech-alternate-picking', 'Alternate picking', 390),
 (2, 'technique', 'tech-economy-picking',   'Economy picking', 400),
 -- Musical styles (pillar 5)
 (5, 'style', 'style-blues-rock', 'Blues and rock: shuffle feel, riffs and phrasing', 10),
 (5, 'style', 'style-latin',      'Salsa and Latin: montuno patterns and clave', 20),
 (5, 'style', 'style-jazz',       'Jazz: swing feel and comping', 30),
 (5, 'style', 'style-rnb',        'R&B and neo-soul: chord embellishments', 40),
 (5, 'style', 'style-pop-fusion', 'Pop and fusion: rhythm parts and modern voicings', 50)
ON DUPLICATE KEY UPDATE name = VALUES(name);
