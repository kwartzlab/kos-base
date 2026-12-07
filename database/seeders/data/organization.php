<?php

/*
 * Organization data for the development base seed: teams, gatekeepers (doors and tools),
 * roles and their permissions. Edit this list to change what every new install starts with,
 * then rebuild base-seed.sql (see README-base-seed.md).
 *
 * Exported 2026-11-20 from kwartzlab's current setup. Ids are renumbered from 1 with no gaps
 * (they do not match production): teams are the Board of Directors (1), the IT Team (2), then
 * the rest alphabetically; gatekeepers are the 4 doors (1 to 4), then the tools grouped by team
 * in team order and sorted by name (a tool without a team would come last). The app never
 * assumes an id: it finds doors by their type. founders.php refers to these ids.
 * Gatekeeper secrets, IP addresses and photos are not here; the builder makes new ones.
 * has_device marks gatekeepers that have hardware reporting to kOS (they get an IP address and
 * record sessions).
 */

return [

    // The day the founders set the lab up: everything in the base seed is dated this day, and the
    // data generator's history starts here.
    'founded_on' => '2018-01-01',

    'teams' => [
        ['id' => 1, 'name' => 'Board of Directors', 'description' => 'The elected Board of Directors'],
        ['id' => 2, 'name' => 'IT Team', 'description' => 'Managing IT infrastructure, kOS, physical access and security'],
        ['id' => 3, 'name' => '3D Printing', 'description' => 'Manages lab\'s 3D Printing infrastructure'],
        ['id' => 4, 'name' => 'Blacksmithing', 'description' => 'Manages the lab\'s Blacksmithing shed, processes, and tools.'],
        ['id' => 5, 'name' => 'CNC Routers', 'description' => 'Manage and oversee all related CNC tools'],
        ['id' => 6, 'name' => 'Communications', 'description' => 'Includes website inquiries, website content, social media, and marketing'],
        ['id' => 7, 'name' => 'Electronics Team', 'description' => 'Manages Electronics'],
        ['id' => 8, 'name' => 'Events & Engagement', 'description' => 'Looks after Artist in Residence Program, Assisting with event coordination, etc'],
        ['id' => 9, 'name' => 'Facilities & Consumables', 'description' => 'General (lab shared) consumables, light bulbs, etc'],
        ['id' => 10, 'name' => 'Grant Writing', 'description' => 'Team dedicated to writing grants for special things.'],
        ['id' => 11, 'name' => 'Kitchen', 'description' => 'Kitchen, excluding recycling/garbage'],
        ['id' => 12, 'name' => 'Laser Team', 'description' => 'Manages Laser Cutter & related infrastructure'],
        ['id' => 13, 'name' => 'Metal Shop', 'description' => 'Manages the Metal Shop & related tools'],
        ['id' => 14, 'name' => 'Pottery', 'description' => 'Ceramics/Pottery team, including kiln operation'],
        ['id' => 15, 'name' => 'Safety', 'description' => 'Looks after lab safety - first aid kids, fire extinguishers, and any lab-wide safety concerns'],
        ['id' => 16, 'name' => 'Storage and Studios', 'description' => 'Manages the shared storage areas, paid storage areas, studios'],
        ['id' => 17, 'name' => 'Textiles', 'description' => 'Responsible for the textiles area'],
        ['id' => 18, 'name' => 'Which Craft Team', 'description' => 'Manages Fabtronics'],
        ['id' => 19, 'name' => 'Wood Shop', 'description' => 'Manages the Wood Shop & related tools'],
    ],

    'gatekeepers' => [
        [ // no team
            'id' => 1, 'name' => 'Members Entrance', 'type' => 'doorway', 'status' => 'enabled',
            'team_id' => 0, 'is_default' => 1, 'has_device' => true,
            'description' => 'Bedford - Members Entrance (parking lot)',
        ],
        [ // no team
            'id' => 2, 'name' => 'Members Entrance 2 - Dumpster Door', 'type' => 'doorway', 'status' => 'enabled',
            'team_id' => 0, 'is_default' => 1, 'has_device' => true,
        ],
        [ // no team
            'id' => 3, 'name' => 'Members Entrance 3 - Blacksmithing Door', 'type' => 'doorway', 'status' => 'enabled',
            'team_id' => 0, 'is_default' => 1, 'has_device' => true,
        ],
        [ // no team
            'id' => 4, 'name' => 'Front Door', 'type' => 'doorway', 'status' => 'disabled',
            'team_id' => 0, 'is_default' => 1, 'has_device' => true,
        ],
        // The 3D printers have no device in production yet; one is about to be installed, so the
        // development data already has it (December 2026).
        [ // 3D Printing
            'id' => 5, 'name' => '3D printers Bambu P1S', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 3, 'is_default' => 0, 'has_device' => true,
        ],
        [ // CNC Routers (Woodshop)
            'id' => 6, 'name' => 'CNC Router - Longmill', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 5, 'is_default' => 0, 'has_device' => false,
        ],
        [ // CNC Routers
            'id' => 7, 'name' => 'CNC Router - Omni 4x4', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 5, 'is_default' => 0, 'has_device' => true,
        ],
        [ // Facilities & Consumables
            'id' => 8, 'name' => 'Pallet Lift', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 9, 'is_default' => 0, 'has_device' => false,
        ],
        [ // Laser Team
            'id' => 9, 'name' => 'Argus Laser Cutter', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 12, 'is_default' => 0, 'has_device' => true,
        ],
        [ // Laser Team
            'id' => 10, 'name' => 'Laser Cutter', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 12, 'is_default' => 0, 'has_device' => true,
            'description' => 'Lockout - Laser Cutter', 'wiki_page' => 'https://wiki.kwartzlab.ca/index.php?title=Laser_Cutters',
        ],
        [ // Metal Shop
            'id' => 11, 'name' => 'Blacksmithing', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 13, 'is_default' => 0, 'has_device' => false,
        ],
        [ // Metal Shop
            'id' => 12, 'name' => 'Metal Shop (CNC) - CNC Mill (Novakon NM-145)', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 13, 'is_default' => 0, 'has_device' => true,
        ],
        [ // Metal Shop
            'id' => 13, 'name' => 'Metal Shop (Jewelry) - Glass Work', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 13, 'is_default' => 0, 'has_device' => false,
        ],
        [ // Metal Shop
            'id' => 14, 'name' => 'Metal Shop (Jewelry) - Gold and Silver Smithing', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 13, 'is_default' => 0, 'has_device' => false,
        ],
        [ // Metal Shop
            'id' => 15, 'name' => 'Metal Shop (Jewelry) - Lapidary', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 13, 'is_default' => 0, 'has_device' => false,
        ],
        [ // Metal Shop
            'id' => 16, 'name' => 'Metal Shop (Jewelry) - Stained Glass', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 13, 'is_default' => 0, 'has_device' => false,
        ],
        [ // Metal Shop
            'id' => 17, 'name' => 'Metal Shop (Machining) - Big Metal Lathe', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 13, 'is_default' => 0, 'has_device' => true,
            'description' => 'Soutbend and Logan metal lathe',
        ],
        [ // Metal Shop
            'id' => 18, 'name' => 'Metal Shop (Machining) - Bridgeport Mill', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 13, 'is_default' => 0, 'has_device' => true,
        ],
        [ // Metal Shop
            'id' => 19, 'name' => 'Metal Shop (Machining) - Small Metal Lathe', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 13, 'is_default' => 0, 'has_device' => false,
        ],
        [ // Metal Shop
            'id' => 20, 'name' => 'Metal Shop (Welding) - MIG Welder', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 13, 'is_default' => 0, 'has_device' => true,
        ],
        [ // Metal Shop
            'id' => 21, 'name' => 'Metal Shop (Welding) - TIG Welder', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 13, 'is_default' => 0, 'has_device' => false,
        ],
        [ // Pottery
            'id' => 22, 'name' => 'Pottery (Kiln)', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 14, 'is_default' => 0, 'has_device' => false,
        ],
        [ // Pottery
            'id' => 23, 'name' => 'Pottery Area', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 14, 'is_default' => 0, 'has_device' => false,
        ],
        [ // Textiles
            'id' => 24, 'name' => 'Coverstitch', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 17, 'is_default' => 0, 'has_device' => false,
        ],
        [ // Textiles
            'id' => 25, 'name' => 'Janome Serger Pro 4dx', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 17, 'is_default' => 0, 'has_device' => false,
        ],
        [ // Textiles
            'id' => 26, 'name' => 'Sewing machine Janome P6700', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 17, 'is_default' => 0, 'has_device' => false,
        ],
        [ // Which Craft Team
            'id' => 27, 'name' => 'Clicker Press', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 18, 'is_default' => 0, 'has_device' => true,
        ],
        [ // Which Craft Team
            'id' => 28, 'name' => 'Embroidery Janome mc550e', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 18, 'is_default' => 0, 'has_device' => false,
        ],
        [ // Which Craft Team
            'id' => 29, 'name' => 'Kobe industrial walking foot machine', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 18, 'is_default' => 0, 'has_device' => false,
        ],
        [ // Wood Shop
            'id' => 30, 'name' => 'Wood - Lathe', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 19, 'is_default' => 0, 'has_device' => false,
        ],
        [ // Wood Shop
            'id' => 31, 'name' => 'Wood Shop - Belt/Disc Sander', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 19, 'is_default' => 0, 'has_device' => true,
        ],
        [ // Wood Shop
            'id' => 32, 'name' => 'Wood Shop - Jointer', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 19, 'is_default' => 0, 'has_device' => true,
        ],
        [ // Wood Shop
            'id' => 33, 'name' => 'Wood Shop - Jointer (NEW)', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 19, 'is_default' => 0, 'has_device' => true,
        ],
        [ // Wood Shop
            'id' => 34, 'name' => 'Wood Shop - Table Saw', 'type' => 'lockout', 'status' => 'enabled',
            'team_id' => 19, 'is_default' => 0, 'has_device' => true,
        ],
    ],

    'roles' => [
        ['id' => 1, 'name' => 'Superusers', 'description' => 'Access to all KwartzlabOS functions',
            'permissions' => []],
        ['id' => 2, 'name' => 'BoD', 'description' => 'Board of Directors',
            'permissions' => ['keys:manage', 'users:manage', 'gatekeepers:manage', 'teams:manage', 'reports:manage', 'reports:all', 'reports:users', 'roles:manage', 'forms:manage']],
        ['id' => 3, 'name' => 'Key fob assigners', 'description' => 'People who are allowed to assign key fobs to new members.',
            'permissions' => ['keys:manage']],
        ['id' => 4, 'name' => 'Bookkeeper', 'description' => null,
            'permissions' => ['users:manage', 'reports:manage', 'reports:users']],
        ['id' => 5, 'name' => 'Approved Trainers', 'description' => 'Trainers that have been approved by the Board of Directors and recorded in the minutes of a Board Meeting',
            'permissions' => []],
        // Not in production's list: the developer tools (/devinfo, and outside production the
        // synthetic data tools), without superuser.
        ['id' => 6, 'name' => 'Developers', 'description' => 'Developer tools: environment info, and outside production the synthetic data tools. Not superusers.',
            'permissions' => ['dev:tools']],
    ],

];
