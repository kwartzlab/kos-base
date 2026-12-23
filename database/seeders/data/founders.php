<?php

/*
 * The founders: named, made-up members every development install starts with.
 *
 * They are the 7 board members, one lead for every team and one trainer for every tool, so each
 * permission and each team or tool page has someone to log in as. Tests and documentation can
 * call them by name. They are active from the seed's start date and the data generator never
 * changes their status. Every founder's password is "secret".
 *
 * Who holds what follows the patterns in kwartzlab's data (2026-11-20):
 *  - Board members are SMEs on the Board of Directors team, the chair is its lead; 2 of the 7
 *    lead a team, 2 are trainers, 4 assign key fobs.
 *  - Trainers cover about 2 tools each, grouped by skill; most leads of tool teams train.
 *  - In kwartzlab's data superusers are IT people, not board members. Here the one superuser is
 *    John Perry, a board member, and the IT lead is not one. The bookkeeper is not on the
 *    board, so that role can be tested on its own.
 *  - Everyone who trains holds the Approved Trainers role and is authorized on what they train.
 *
 * Fields: member_id (also the user id), names, pronouns, address (made up: a real street with a
 * house number that does not exist, from pick-founder-addresses.py), app roles, leads (team ids),
 * trains (gatekeeper ids), fob (the raw key fob code; the database stores its md5).
 * Ids refer to organization.php. Emails are first.last@example.com.
 */

return [
    // ---- Board of Directors ----------------------------------------------------------------
    ['member_id' => 1, 'first_name' => 'Jane', 'last_name' => 'Sagan', 'pronouns' => 'she/her',
        'address' => '296 Saginaw Pky', 'city' => 'Cambridge', 'postal' => 'N1T 1R8',
        'roles' => ['BoD', 'Key fob assigners', 'Developers'], 'leads' => [1], 'trains' => []],  // chair; the default testing persona (developer tools, not a superuser)
    ['member_id' => 2, 'first_name' => 'Katherine', 'first_preferred' => 'Kathy', 'last_name' => 'Perry', 'pronouns' => 'she/her',
        'address' => '14 Weneil Dr', 'city' => 'Freelton', 'postal' => 'L8B 0Z6',
        'roles' => ['BoD', 'Key fob assigners'], 'leads' => [6], 'trains' => []],          // Communications
    ['member_id' => 3, 'first_name' => 'Zoë', 'last_name' => 'Boutin Perry', 'pronouns' => 'she/her',
        'address' => '518 Woodfield Crt', 'city' => 'Kitchener', 'postal' => 'N2P 2S8',
        'roles' => ['BoD', 'Key fob assigners', 'Approved Trainers'], 'leads' => [], 'trains' => [20, 21]],      // MIG, TIG
    ['member_id' => 4, 'first_name' => 'John', 'last_name' => 'Perry', 'pronouns' => 'he/him',
        'address' => '194 Copper Leaf St', 'city' => 'Kitchener', 'postal' => 'N2E 3W1',
        'roles' => ['BoD', 'Key fob assigners', 'Approved Trainers', 'Superusers'], 'leads' => [], 'trains' => [30]], // wood lathe; the only superuser
    ['member_id' => 5, 'first_name' => 'Jared', 'last_name' => 'Dirac', 'pronouns' => 'he/them', 'show_pronouns' => 1,
        'address' => '42 Blake St', 'city' => 'Stratford', 'postal' => 'N5A 2C3',
        'roles' => ['BoD'], 'leads' => [], 'trains' => []],
    ['member_id' => 6, 'first_name' => 'Alan', 'last_name' => 'Rosenthal', 'pronouns' => 'he/him',
        'address' => '223 Bankside Dr', 'city' => 'Kitchener', 'postal' => 'N2N 3E5',
        'roles' => ['BoD'], 'leads' => [], 'trains' => []],                                 // treasurer
    ['member_id' => 7, 'first_name' => 'Jesse', 'last_name' => 'Gonzales', 'pronouns' => 'she/her',
        'address' => '128 Elliott St', 'city' => 'Cambridge', 'postal' => 'N1R 2J8',
        'roles' => ['BoD'], 'leads' => [], 'trains' => []],                                 // secretary

    // ---- Team leads (most also train their team's tools) ------------------------------------
    ['member_id' => 8, 'first_name' => 'Harry', 'last_name' => 'Wilson', 'pronouns' => 'he/him',
        'address' => '98 Blythwood Rd', 'city' => 'Waterloo', 'postal' => 'N2L 4A2',
        'roles' => [], 'leads' => [2], 'trains' => []],                                     // IT Team
    ['member_id' => 9, 'first_name' => 'Ode', 'last_name' => 'Abumwe', 'pronouns' => 'they/them',
        'address' => '25 Rockcliffe Dr', 'city' => 'Kitchener', 'postal' => 'N2R 1W5',
        'roles' => [], 'leads' => [7], 'trains' => []],                                     // Electronics
    ['member_id' => 10, 'first_name' => 'Gretchen', 'last_name' => 'Trujillo', 'pronouns' => 'she/her',
        'address' => '509 Drummerhill Cres', 'city' => 'Waterloo', 'postal' => 'N2T 1G3',
        'roles' => ['Approved Trainers'], 'leads' => [13], 'trains' => [17, 18, 19]],        // Metal Shop: mill, lathes
    ['member_id' => 11, 'first_name' => 'Hafte', 'last_name' => 'Sorvalh', 'pronouns' => 'they/them',
        'address' => '23 Faircrest Crt', 'city' => 'Kitchener', 'postal' => 'N2E 2P7',
        'roles' => ['Approved Trainers'], 'leads' => [19], 'trains' => [31, 32, 33, 34]],    // Wood Shop
    ['member_id' => 12, 'first_name' => 'Rafe', 'last_name' => 'Daquin', 'pronouns' => 'he/them',
        'address' => '9 Second Ave', 'city' => 'Brantford', 'postal' => 'N3S 6P9',
        'roles' => ['Approved Trainers'], 'leads' => [12], 'trains' => [9, 10]],             // Laser Team
    ['member_id' => 13, 'first_name' => 'Charles', 'last_name' => 'Boutin', 'pronouns' => 'he/him',
        'address' => '111 Sixth Ave', 'city' => 'Kitchener', 'postal' => 'N2C 1P9',
        'roles' => ['Approved Trainers'], 'leads' => [3], 'trains' => [5]],                // 3D Printing
    ['member_id' => 14, 'first_name' => 'Leon', 'last_name' => 'Deak', 'pronouns' => 'he/him',
        'address' => '146 Hollybrook Trail', 'city' => 'Kitchener', 'postal' => 'N2R 0M2',
        'roles' => ['Approved Trainers'], 'leads' => [5], 'trains' => [6, 7]],            // CNC Routers
    ['member_id' => 15, 'first_name' => 'Thomas', 'first_preferred' => 'Tom', 'last_name' => 'Jane', 'pronouns' => 'he/him',
        'address' => '49 Ridgeview Cres', 'city' => 'Waterloo', 'postal' => 'N2L 2R1',
        'roles' => ['Approved Trainers'], 'leads' => [17], 'trains' => [24, 25, 26]],       // Textiles
    ['member_id' => 16, 'first_name' => 'Savitri', 'last_name' => 'Guntupalli', 'pronouns' => 'she/them',
        'address' => '13 Schroder Cres', 'city' => 'Guelph', 'postal' => 'N1E 7B1',
        'roles' => ['Approved Trainers'], 'leads' => [4], 'trains' => [11]],               // Blacksmithing
    ['member_id' => 17, 'first_name' => 'Aftab', 'last_name' => 'Chengelpet', 'pronouns' => 'he/him', 'show_pronouns' => 1,
        'address' => '763 Wood Lily St', 'city' => 'Waterloo', 'postal' => 'N2V 0E4',
        'roles' => ['Approved Trainers'], 'leads' => [18], 'trains' => [27]],                // Which Craft: clicker press
    ['member_id' => 18, 'first_name' => 'Samuel', 'last_name' => 'Rybicki', 'pronouns' => 'he/him',
        'address' => '13 Richter St', 'city' => 'Brantford', 'postal' => 'N3T 6M2',
        'roles' => ['Approved Trainers'], 'leads' => [14], 'trains' => [22, 23]],           // Pottery
    ['member_id' => 19, 'first_name' => 'Danielle', 'last_name' => 'Lowen', 'pronouns' => 'she/her',
        'address' => '644 Reserve Ave S', 'city' => 'Listowel', 'postal' => 'N4W 2L1',
        'roles' => ['Approved Trainers'], 'leads' => [9], 'trains' => [8]],               // Facilities: pallet lift
    ['member_id' => 20, 'first_name' => 'Tarsem', 'last_name' => 'Gau', 'pronouns' => 'he/him',
        'address' => '8 McCulloch St', 'city' => 'Stratford', 'postal' => 'N5A 2V7',
        'roles' => [], 'leads' => [16], 'trains' => []],                                     // Storage and Studios
    ['member_id' => 21, 'first_name' => 'Hart', 'last_name' => 'Schmidt', 'pronouns' => 'he/him',
        'address' => '118 Mount Pleasant St', 'city' => 'Brantford', 'postal' => 'N3T 1T3',
        'roles' => [], 'leads' => [11], 'trains' => []],                                    // Kitchen
    ['member_id' => 22, 'first_name' => 'Susan', 'last_name' => 'Fletcher', 'pronouns' => 'she/her',
        'address' => '143 Longboat Run W', 'city' => 'Brantford', 'postal' => 'N3T 0R9',
        'roles' => ['Key fob assigners'], 'leads' => [8], 'trains' => []],                 // Events & Engagement
    ['member_id' => 23, 'first_name' => 'Margaret', 'first_preferred' => 'Maggie', 'last_name' => 'Glenn', 'pronouns' => 'she/her',
        'address' => '548 Canterbury St', 'city' => 'Woodstock', 'postal' => 'N4S 4K9',
        'roles' => ['Key fob assigners'], 'leads' => [15], 'trains' => []],                 // Safety
    ['member_id' => 24, 'first_name' => 'Manfred', 'last_name' => 'Trujillo', 'pronouns' => 'he/him',
        'address' => '98 Callaway Dr', 'city' => 'Cambridge', 'postal' => 'N3C 0B2',
        'roles' => ['Bookkeeper'], 'leads' => [10], 'trains' => []],                        // Grant Writing

    // ---- Trainers who do not lead a team ------------------------------------------------------
    ['member_id' => 25, 'first_name' => 'Jann', 'last_name' => 'Kranjic', 'pronouns' => 'he/him',
        'address' => '427 Lexington Rd', 'city' => 'Waterloo', 'postal' => 'N2K 2K1',
        'roles' => ['Approved Trainers'], 'leads' => [], 'trains' => [28, 29]],             // walking foot, embroidery
    ['member_id' => 26, 'first_name' => 'Beata', 'last_name' => 'Novik', 'pronouns' => 'she/her',
        'address' => '68 Macklin St', 'city' => 'Brantford', 'postal' => 'N3V 0B7',
        'roles' => ['Approved Trainers'], 'leads' => [], 'trains' => [12]],                 // CNC mill
    ['member_id' => 27, 'first_name' => 'Sophia', 'last_name' => 'Coloma', 'pronouns' => 'she/her',
        'address' => '583 Glendene Cres', 'city' => 'Waterloo', 'postal' => 'N2L 4P3',
        'roles' => ['Approved Trainers'], 'leads' => [], 'trains' => [13, 16]],             // stained glass, glass work
    ['member_id' => 28, 'first_name' => 'Elizabeth', 'first_preferred' => 'Liz', 'last_name' => 'Egan', 'pronouns' => 'she/her',
        'address' => '370 Lancaster St W', 'city' => 'Kitchener', 'postal' => 'N2H 4V7',
        'roles' => ['Approved Trainers'], 'leads' => [], 'trains' => [14, 15]],             // lapidary, gold and silver
];
