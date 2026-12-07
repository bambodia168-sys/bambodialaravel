<?php
return [
    'enabled'=>env('SOCIAL_MEDIA_MANAGER_ENABLED',false),
    'oauth_enabled'=>env('SOCIAL_MEDIA_OAUTH_ENABLED',false),
    'live_publishing_enabled'=>env('SOCIAL_MEDIA_LIVE_PUBLISHING_ENABLED',false),
    'linkedin_member_publishing_enabled'=>env('SOCIAL_MEDIA_LINKEDIN_MEMBER_PUBLISHING_ENABLED',false),
    'scheduled_publishing_enabled'=>env('SOCIAL_MEDIA_SCHEDULED_PUBLISHING_ENABLED',false),
    'timezone'=>'Asia/Phnom_Penh',
    'video_enabled'=>env('SOCIAL_MEDIA_VIDEO_PUBLISHING_ENABLED',false),
    'linkedin_member_video_enabled'=>env('SOCIAL_MEDIA_LINKEDIN_MEMBER_VIDEO_ENABLED',false),
    'video_max_kb'=>(int) env('SOCIAL_MEDIA_VIDEO_MAX_KB',102400),
    'facebook'=>[
        'client_id'=>env('SOCIAL_MEDIA_FACEBOOK_APP_ID'),
        'client_secret'=>env('SOCIAL_MEDIA_FACEBOOK_APP_SECRET'),
        'version'=>env('SOCIAL_MEDIA_FACEBOOK_GRAPH_VERSION'),
    ],
    'linkedin'=>[
        'client_id'=>env('SOCIAL_MEDIA_LINKEDIN_CLIENT_ID'),
        'client_secret'=>env('SOCIAL_MEDIA_LINKEDIN_CLIENT_SECRET'),
        'version'=>env('SOCIAL_MEDIA_LINKEDIN_VERSION'),
    ],
];
