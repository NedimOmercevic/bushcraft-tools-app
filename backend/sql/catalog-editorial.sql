-- Update the original sample entries only. Locally edited descriptions and custom items are preserved.
START TRANSACTION;
UPDATE tools SET description = 'A forest axe for limbing fallen trees and felling small trees. Its longer handle offers more reach than a hatchet.'
WHERE id = 1 AND name = 'Small Forest Axe' AND description = 'Classic Scandinavian forest axe for felling small trees and splitting kindling.';
UPDATE tools SET description = 'A compact hatchet for trimming branches and preparing kindling. Its short handle is easy to pack for camp.'
WHERE id = 2 AND name = 'Wildlife Hatchet' AND description = 'Compact hatchet for camp chores and carving.';
UPDATE tools SET description = 'A fixed-blade camp knife for carving and general woodwork. Wipe the carbon-steel blade dry after use.'
WHERE id = 3 AND name = 'Mora Companion Heavy Duty' AND description = 'Carbon-steel bushcraft knife with a high-vis handle.';
UPDATE tools SET brand = 'Fällkniven', description = 'A fixed-blade outdoor knife with a convex edge for working wood and general camp cutting.'
WHERE id = 4 AND name = 'S1 Forest Knife' AND brand = 'Helle' AND description = 'Birch-handle laminated-steel knife for carving and food prep.';
UPDATE tools SET description = 'A compact spark rod and striker for lighting prepared tinder. Useful as a backup to matches or a lighter.'
WHERE id = 5 AND name = 'Scout Firesteel' AND description = '2,900-strike ferrocerium rod with striker.';
UPDATE tools SET description = 'A portable tinder box for keeping fire-lighting supplies together, such as char cloth and a striker.'
WHERE id = 6 AND name = 'Tinderbox Kit' AND description = 'Tin with char cloth, fatwood, and a compact striker.';
UPDATE tools SET brand = 'Warbonnet Outdoors', description = 'A hammock tarp with end doors that can be closed for added coverage from wind and rain.'
WHERE id = 7 AND name = 'Superfly Tarp' AND brand = 'DD Hammocks' AND description = '3×3 m silnylon tarp for a quick overhead shelter.';
UPDATE tools SET description = 'A packable outer cover for a sleeping bag that helps protect your sleep system from wind and rain.'
WHERE id = 8 AND name = 'Bivi Bag' AND description = 'Lightweight emergency bivouac bag.';
COMMIT;