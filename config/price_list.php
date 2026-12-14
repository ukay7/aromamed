<?php

// Aroma Med Spa price list (supplied by the client, December 2026).
// Durations and buffers are starting values: staff can change them per branch
// under Services & pricing after loading. Prices are in the branch currency.
// Each service: [name, duration minutes, price, package sessions, package price, description].

return [
    'categories' => [
        'Laser Hair Removal' => [
            'color' => '#6b2f50',
            'buffer' => 10,
            'package_valid_days' => 365,
            'services' => [
                ['Laser Hair Removal – Face', 20, 70, 6, 400, 'Painless laser hair removal for the full face.'],
                ['Laser Hair Removal – Face & Neck', 30, 85, 6, 500, 'Painless laser hair removal for the face and neck.'],
                ['Laser Hair Removal – Upper Lip', 15, 35, 6, 190, 'Quick, painless laser treatment for the upper lip.'],
                ['Laser Hair Removal – Underarms', 15, 49, 6, 280, 'Painless laser hair removal for both underarms.'],
                ['Laser Hair Removal – Full Legs', 60, 160, 6, 900, 'Painless laser hair removal from thigh to ankle.'],
                ['Laser Hair Removal – Lower Legs', 40, 90, 6, 500, 'Painless laser hair removal from knee to ankle.'],
                ['Laser Hair Removal – Full Arms', 45, 150, 6, 900, 'Painless laser hair removal for both full arms.'],
                ['Laser Hair Removal – Forearms', 30, 80, 6, 450, 'Painless laser hair removal for both forearms.'],
                ['Laser Hair Removal – Brazilian', 30, 80, 6, 450, 'Painless Brazilian laser hair removal.'],
                ['Laser Hair Removal – Full Brazilian', 40, 85, 6, 500, 'Painless full Brazilian laser hair removal.'],
                ['Laser Hair Removal – Bikini Line', 20, 50, 6, 280, 'Painless laser hair removal along the bikini line.'],
                ['Laser Hair Removal – Full Body', 120, 299, 6, 1550, 'Painless laser hair removal for the full body.'],
            ],
        ],
        'Skin Treatments' => [
            'color' => '#b38a5c',
            'buffer' => 15,
            'package_valid_days' => 180,
            'services' => [
                ['HydraFacial Signature (60 min)', 60, 129, 3, 350, 'Cleanse, exfoliate, extract and hydrate in one signature HydraFacial.'],
                ['HydraFacial Signature (90 min)', 90, 149, 3, 400, 'The extended signature HydraFacial with extra time for hydration.'],
                ['HydraFacial Ultra Meso Deluxe (60 min)', 60, 149, 3, 400, 'HydraFacial with Ultra Meso infusion for deeper glow.'],
                ['HydraFacial Ultra Meso Deluxe (90 min)', 90, 199, 3, 550, 'The extended Ultra Meso Deluxe HydraFacial.'],
                ['HydraFacial Ultra Meso DNA Salmon PDRN (90 min)', 90, 249, 3, 600, 'HydraFacial with salmon DNA (PDRN) for repair and renewal.'],
                ['Acne Treatment', 60, 149, 3, 400, 'Targeted clinical treatment for active acne and congestion.'],
                ['Microneedling', 75, 199, 3, 550, 'Collagen-induction microneedling for texture, scars and fine lines.'],
                ['Chemical Peel', 45, 150, null, null, 'A professional peel to brighten and refine the skin.'],
                ['Microdermabrasion with Hydro-Jelly Mask', 45, 89, null, null, 'Microdermabrasion finished with a soothing hydro-jelly mask.'],
            ],
        ],
        'Body Treatments' => [
            'color' => '#5d7a6e',
            'buffer' => 15,
            'package_valid_days' => 365,
            'services' => [
                ['Body Contouring', 60, 120, 6, 650, 'Non-invasive body contouring to sculpt and tone.'],
                ['Wood Therapy & Cellulite Treatment', 60, 140, 6, 800, 'Wood therapy massage to smooth cellulite and contour.'],
                ['Pink Intimate System', 30, 150, 3, 400, 'Gentle brightening treatment for delicate areas.'],
            ],
        ],
    ],

    // Created only when "test team & users" is requested. Emails get the branch slug added.
    'team' => [
        ['name' => 'Dr. Sarah Malik', 'login' => 'sarah', 'role' => 'Practitioner', 'specialty' => 'Laser & skin specialist', 'color' => '#6b2f50', 'categories' => ['Laser Hair Removal', 'Skin Treatments']],
        ['name' => 'Nadia Rahman', 'login' => 'nadia', 'role' => 'Practitioner', 'specialty' => 'Skin & body therapist', 'color' => '#b38a5c', 'categories' => ['Skin Treatments', 'Body Treatments']],
        ['name' => 'Front Desk', 'login' => 'frontdesk', 'role' => 'Receptionist', 'specialty' => null],
    ],
];
