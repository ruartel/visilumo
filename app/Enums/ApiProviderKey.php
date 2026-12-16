<?php

namespace App\Enums;

/** External providers whose usage and cost are tracked. */
enum ApiProviderKey: string
{
    case OpenAi = 'openai';
    case Anthropic = 'anthropic';
    case Gemini = 'gemini';
    case Perplexity = 'perplexity';
    case GooglePlaces = 'google_places';
    case GooglePageSpeed = 'google_pagespeed';
    case DataForSeo = 'dataforseo';
    case SearchApi = 'search_api';
    case ICount = 'icount';
    case PaymentGateway = 'payment_gateway';
    case Fake = 'fake';
}
