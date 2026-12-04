<?php

// Skill dictionary used for matching. canonical name => aliases (all matched case-insensitively as whole words/phrases).
// "type" separates technical from soft skills so the match page can show both honestly.
return [
    'technical' => [
        'php' => ['php'], 'laravel' => ['laravel'], 'symfony' => ['symfony'], 'wordpress' => ['wordpress'], 'javascript' => ['javascript', 'js', 'ecmascript'], 'typescript' => ['typescript'],
        'node.js' => ['node.js', 'nodejs', 'node'], 'react' => ['react', 'react.js', 'reactjs'], 'vue' => ['vue', 'vue.js', 'vuejs'], 'angular' => ['angular', 'angularjs'], 'next.js' => ['next.js', 'nextjs'],
        'html' => ['html', 'html5'], 'css' => ['css', 'css3', 'sass', 'scss'], 'tailwind' => ['tailwind', 'tailwindcss'], 'python' => ['python'], 'django' => ['django'], 'flask' => ['flask'], 'fastapi' => ['fastapi'],
        'java' => ['java'], 'spring' => ['spring', 'spring boot'], 'kotlin' => ['kotlin'], 'swift' => ['swift'], 'c#' => ['c#', 'csharp'], '.net' => ['.net', 'dotnet', 'asp.net'], 'c++' => ['c++', 'cpp'], 'c' => [],
        'go' => ['golang'], 'rust' => ['rust'], 'ruby' => ['ruby'], 'rails' => ['rails', 'ruby on rails'], 'scala' => ['scala'], 'elixir' => ['elixir'], 'r' => [], 'matlab' => ['matlab'],
        'sql' => ['sql'], 'mysql' => ['mysql'], 'postgresql' => ['postgresql', 'postgres'], 'mongodb' => ['mongodb', 'mongo'], 'redis' => ['redis'], 'elasticsearch' => ['elasticsearch', 'opensearch'], 'sqlite' => ['sqlite'],
        'oracle' => ['oracle'], 'sql server' => ['sql server', 'mssql'], 'kafka' => ['kafka'], 'rabbitmq' => ['rabbitmq'], 'graphql' => ['graphql'], 'rest api' => ['rest', 'rest api', 'rest apis', 'restful', 'api', 'apis'],
        'microservices' => ['microservices', 'microservice'], 'docker' => ['docker'], 'kubernetes' => ['kubernetes', 'k8s'], 'terraform' => ['terraform'], 'ansible' => ['ansible'], 'aws' => ['aws', 'amazon web services', 's3', 'ec2', 'eks'],
        'azure' => ['azure'], 'gcp' => ['gcp', 'google cloud'], 'linux' => ['linux'], 'git' => ['git', 'github', 'gitlab'], 'ci/cd' => ['ci/cd', 'cicd', 'jenkins', 'github actions'], 'devops' => ['devops'],
        'machine learning' => ['machine learning', 'ml'], 'deep learning' => ['deep learning'], 'nlp' => ['nlp', 'natural language processing'], 'pytorch' => ['pytorch'], 'tensorflow' => ['tensorflow'],
        'data analysis' => ['data analysis', 'data analytics', 'analytics'], 'pandas' => ['pandas'], 'spark' => ['spark', 'pyspark'], 'tableau' => ['tableau'], 'power bi' => ['power bi', 'powerbi'], 'excel' => ['excel'],
        'android' => ['android'], 'ios' => ['ios'], 'flutter' => ['flutter'], 'react native' => ['react native'], 'selenium' => ['selenium'], 'cypress' => ['cypress'], 'playwright' => ['playwright'],
        'pest' => ['pest', 'phpunit'], 'jest' => ['jest'], 'testing' => ['unit testing', 'test automation', 'qa'], 'security' => ['cybersecurity', 'infosec', 'owasp', 'siem', 'devsecops', 'penetration testing', 'application security'], 'figma' => ['figma'], 'photoshop' => ['photoshop'],
        'seo' => ['seo'], 'salesforce' => ['salesforce'], 'sap' => ['sap'], 'jira' => ['jira'], 'agile' => ['agile', 'scrum', 'kanban'], 'blockchain' => ['blockchain', 'solidity', 'web3'],
        // Added in MATCH2 from the 500 real Himalayas job texts (each term kept only when it appears in at least 5 jobs of at least 5 different companies).
        'ai' => ['ai', 'artificial intelligence', 'generative ai', 'genai'], 'llm' => ['llm', 'llms', 'large language model', 'large language models'], 'saas' => ['saas'],
        'crm' => ['crm', 'hubspot', 'zendesk'], 'etl' => ['etl', 'elt', 'data pipeline', 'data pipelines'], 'snowflake' => ['snowflake'], 'databricks' => ['databricks'], 'bigquery' => ['bigquery'],
        'airflow' => ['airflow'], 'nosql' => ['nosql'], 'observability' => ['observability', 'datadog', 'grafana', 'prometheus', 'opentelemetry'], 'sre' => ['sre', 'site reliability'],
        'infrastructure as code' => ['infrastructure as code', 'iac', 'cloudformation', 'pulumi'], 'shell scripting' => ['bash', 'powershell', 'shell scripting'], 'ux' => ['ux', 'ui/ux', 'user experience'],
        'identity and access' => ['oauth', 'saml', 'sso', 'okta', 'ldap', 'oidc', 'rbac'], 'compliance frameworks' => ['gdpr', 'hipaa', 'sox', 'pci', 'soc 2', 'iso 27001', 'fedramp', 'nist'],
        'erp' => ['erp', 'netsuite', 'workday'], 'bi tools' => ['looker', 'metabase', 'business intelligence'], 'workflow automation' => ['zapier', 'workato', 'n8n', 'workflow automation'], 'powerpoint' => ['powerpoint'],
    ],
    'soft' => [
        'leadership' => ['leadership', 'team leadership', 'team lead'], 'communication' => ['communication', 'communication skills'], 'teamwork' => ['teamwork', 'collaboration', 'team player'],
        'problem solving' => ['problem solving', 'problem-solving'], 'mentoring' => ['mentoring', 'coaching'], 'project management' => ['project management'], 'stakeholder management' => ['stakeholder management'],
        'time management' => ['time management'], 'adaptability' => ['adaptability', 'flexibility'], 'negotiation' => ['negotiation'], 'presentation' => ['presentation skills', 'public speaking'],
    ],
];
