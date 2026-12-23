<?php

/*
 | The words on the website that the clinic can change.
 |
 | "about" holds the starting texts of the About page. They are edited in Clinic settings → Website;
 | a setting that was never saved, or is saved empty, shows the text here.
 | "faqs" are the starting questions. Each branch gets its own copy in Website FAQs, where they are edited.
 |
 | {clinic}, {phone}, {email} and {notice} are replaced with the clinic's own details when the page is shown,
 | so the texts stay right when a phone number or the booking notice changes.
 */

return [
    'about' => [
        'about_intro' => 'Laser, skin and body care with a personal plan for every client.',
        'about_title' => 'Dedicated to healthy, confident skin',
        'about_text' => "{clinic} was built on a simple idea: great results come from listening first. We take time to understand your skin, your goals and your routine, then build a plan with treatments that suit you, never more than you need.\n\nOur certified practitioners use medical-grade lasers and devices, follow every treatment with clear aftercare advice, and book your next session with you so you stay on track.",
        'about_points' => "Certified practitioners\nMedical-grade devices\nA plan for every client\nFollow-ups booked for you",
        'about_promises_title' => 'Three promises to every client',
        'about_promises' => "Honest advice: We recommend only what your skin needs, explain the number of sessions up front and show every price before you book.\nSafety first: We review your skin and health before treatment, use medical-grade devices and give you clear aftercare.\nCare that continues: We keep your plan on file, track your package sessions and call to book your next visit.",
        'about_team_title' => 'Matched with the right practitioner',
        'about_team_text' => 'You book the treatment and the time. When you arrive, we match you with a certified practitioner who is free for your visit, so you always get the earliest good time.',
        'about_team_points' => "Trained for each treatment: Every practitioner is trained and certified for the treatments they do.\nYour history on file: Your notes and plan are ready, whoever treats you.",
    ],

    'faqs' => [
        ['How do I book?', 'Choose a treatment, pick one of the open times and add it to your cart. You can add several treatments, for yourself or someone else, and check out once. We send your confirmation by email.'],
        ['Do I pay online?', 'No. Booking online is free. You pay at the clinic after your visit, and you can use a gift card too.'],
        ['Can I choose my practitioner?', 'Online you choose the treatment and the time. The clinic matches you with a certified practitioner who is free then, and you meet them when you check in. If you would like someone in particular, call {phone}.'],
        ['How far ahead should I book?', 'Online bookings need at least {notice} of notice so we can prepare for you. For a sooner visit, call {phone}.'],
        ['Can I change or cancel a booking?', 'Yes. Sign in to your account to see and cancel your bookings, or call us and we will move it for you.'],
        ['How do packages and gift cards work?', 'A package covers several sessions of one treatment at a lower price per visit, and your account shows the sessions left. Gift cards can be bought for $25 to $1,000 or for a full package, and we email them with your message.'],
    ],
];
