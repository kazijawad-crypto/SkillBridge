<?php

/*
 SkillBridge Shared Configuration
*/

return [

    /*
    Project categories
    */
    'categories' => [
        'web_development'    => 'Web Development',
        'mobile_development' => 'Mobile Development',
        'design'             => 'Design & Creative',
        'writing'            => 'Writing & Translation',
        'data_science'       => 'Data Science & Analytics',
        'devops'             => 'DevOps & Cloud',
        'marketing'          => 'Marketing & SEO',
        'video_audio'        => 'Video & Audio',
        'other'              => 'Other',
    ],

    /*
    Experience levels required for a project
    */
    'experience_levels' => [
        'junior' => 'Junior',
        'mid'    => 'Mid-level',
        'senior' => 'Senior',
    ],

    /*
    Work arrangements
    */
    'work_arrangements' => [
        'remote'  => 'Remote',
        'onsite'  => 'On-site',
        'hybrid'  => 'Hybrid',
    ],

    /*
    Freelancer availability options (used on freelancer profile)
    */
    'availability_options' => [
        'full_time' => 'Full-time',
        'part_time' => 'Part-time',
        'contract'  => 'Contract / Project-based',
    ],

    /*
    Skill proficiency levels 
    */
    'proficiency_levels' => [
        1 => 'Beginner',
        2 => 'Elementary',
        3 => 'Intermediate',
        4 => 'Advanced',
        5 => 'Expert',
    ],

    /*
    Portfolio item types
    */
    'portfolio_types' => [
        'project'     => 'Project Sample',
        'certificate' => 'Certificate',
        'link'        => 'Work Link',
    ],

    /*
    User roles (admin excluded)
    */
    'roles' => ['client', 'freelancer', 'admin'],

    'registration_roles' => ['client', 'freelancer'],

    /*
    Weighted scoring factors for F1 (Skill-based freelancer matching). Sum = 100
    */
    'matching_weights' => [
        'skills'       => 40,
        'experience'   => 15,
        'portfolio'    => 15,
        'availability' => 10,
        'budget'       => 10,
        'preferences'  => 10,
    ],

    /*
    Weighted scoring factors for F2 (Project recommendation engine). Sum = 100
    */
    'recommendation_weights' => [
        'skills'       => 45,
        'category'     => 15,
        'experience'   => 15,
        'deadline'     => 10,
        'interactions' => 15,
    ],

];

