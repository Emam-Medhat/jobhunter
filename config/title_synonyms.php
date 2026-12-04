<?php

/**
 * Role words that mean the same thing in job titles. Each group is matched as a whole word or phrase and replaced by one tag
 * before two titles are compared, so "Back-end Developer" and "Software Engineer (Backend)" share tags. Kept short and literal on
 * purpose: a bare "engineer" is NOT a synonym of "developer" (a mechanical engineer is not a developer).
 */
return [
    'dev' => ['developer', 'software developer', 'software engineer', 'programmer', 'swe', 'مطور', 'مطور برمجيات', 'مبرمج', 'مهندس برمجيات'],
    'backend' => ['backend', 'back-end', 'back end', 'server-side', 'server side', 'باك اند'],
    'frontend' => ['frontend', 'front-end', 'front end', 'ui developer', 'فرونت اند'],
    'fullstack' => ['fullstack', 'full-stack', 'full stack'],
    'mobile' => ['mobile', 'android', 'ios', 'flutter', 'react native'],
    'devops' => ['devops', 'sre', 'site reliability', 'platform engineer', 'infrastructure engineer', 'cloud engineer'],
    'data' => ['data analyst', 'data analytics', 'bi analyst', 'business intelligence'],
    'datasci' => ['data scientist', 'machine learning', 'ml engineer', 'ai engineer'],
    'dataeng' => ['data engineer', 'etl'],
    'qa' => ['qa', 'quality assurance', 'tester', 'test engineer', 'sdet'],
    'pm' => ['product manager', 'product owner'],
    'design' => ['designer', 'ux', 'ui/ux', 'product designer'],
    'support' => ['customer support', 'customer service', 'support specialist', 'help desk', 'helpdesk'],
    'marketing' => ['marketing', 'digital marketing', 'seo', 'content marketing'],
    'sales' => ['sales', 'business development', 'account executive'],
    'hr' => ['recruiter', 'talent acquisition', 'human resources', 'hr'],
    'accountant' => ['accountant', 'accounting', 'finance analyst'],
];
