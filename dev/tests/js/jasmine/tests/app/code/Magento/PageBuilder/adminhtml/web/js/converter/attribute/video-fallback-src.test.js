/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */

/* eslint-disable max-nested-callbacks */
define([
    'squire'
], function (Squire) {
    'use strict'; // eslint-disable-line strict

    var injector = new Squire(),
        mocks = {
            'Magento_PageBuilder/js/config': {
                getConfig: function () {
                    return 'http://example.com/media/';
                }
            }
        },
        VideoFallbackSrc,
        BackgroundType,
        BackgroundImages;

    describe('Magento_PageBuilder/js/converter/attribute/video-fallback-src', function () {
        var model;

        beforeEach(function (done) {
            injector.mock(mocks);
            injector.require([
                'Magento_PageBuilder/js/converter/attribute/video-fallback-src',
                'Magento_PageBuilder/js/mass-converter/background-type',
                'Magento_PageBuilder/js/mass-converter/background-images'
            ], function (module, backgroundType, backgroundImages) {
                VideoFallbackSrc = module;
                BackgroundType = backgroundType;
                BackgroundImages = backgroundImages;
                model = new VideoFallbackSrc();
                done();
            });
        });

        describe('toDom', function () {
            it('Should return false when empty on an image background', function () {
                expect(model.toDom('video_fallback_image', {
                    background_type: 'image',
                    video_fallback_image: []
                })).toBe(false);
            });

            it('Should return false when the value is missing', function () {
                expect(model.toDom('video_fallback_image', {
                    background_type: 'image'
                })).toBe(false);
            });

            it('Should return an empty string when empty on a video background', function () {
                expect(model.toDom('video_fallback_image', {
                    background_type: 'video',
                    video_fallback_image: []
                })).toBe('');
            });

            it('Should return a media directive on a video background', function () {
                expect(model.toDom('video_fallback_image', {
                    background_type: 'video',
                    video_fallback_image: [
                        {
                            url: 'http://example.com/media/fallback.jpg'
                        }
                    ]
                })).toBe('{{media url=fallback.jpg}}');
            });

            it('Should return a media directive on an image background', function () {
                expect(model.toDom('video_fallback_image', {
                    background_type: 'image',
                    video_fallback_image: [
                        {
                            url: 'http://example.com/media/fallback.jpg'
                        }
                    ]
                })).toBe('{{media url=fallback.jpg}}');
            });
        });

        describe('fromDom', function () {
            it('Should return an empty string when the attribute is absent', function () {
                expect(model.fromDom(null)).toBe('');
                expect(model.fromDom(undefined)).toBe('');
                expect(model.fromDom('')).toBe('');
            });

            it('Should decode a media directive into an image object', function () {
                expect(model.fromDom('{{media url=fallback.jpg}}')[0].url)
                    .toBe('http://example.com/media/fallback.jpg');
            });
        });

        describe('Row appearance mass conversion', function () {
            it('Should omit the fallback image after switching from video to image', function () {
                var data = {
                    background_type: 'video',
                    background_image: [],
                    mobile_image: [],
                    video_source: 'https://www.youtube.com/watch?v=aqz-KE-bpKQ',
                    video_fallback_image: [{url: 'http://example.com/media/fallback.jpg'}],
                    video_overlay_color: ''
                };

                expect(model.toDom('video_fallback_image', data)).toBe('{{media url=fallback.jpg}}');
                data.background_type = 'image';
                data = new BackgroundType().toDom(data, {
                    attribute_name: 'background_type',
                    desktop_image_variable: 'background_image',
                    mobile_image_variable: 'mobile_image',
                    video_source_variable: 'video_source',
                    video_fallback_image_variable: 'video_fallback_image',
                    video_overlay_color_variable: 'video_overlay_color'
                });
                data = new BackgroundImages().toDom(data, {
                    attribute_name: 'background_images',
                    desktop_image_variable: 'background_image',
                    mobile_image_variable: 'mobile_image'
                });

                expect(data.video_source).toBe(null);
                expect(data.video_fallback_image).toEqual([]);
                expect(model.toDom('video_fallback_image', data)).toBe(false);
            });
        });

        describe('round trip', function () {
            it('Should recover an empty value when the attribute was omitted', function () {
                expect(model.fromDom(model.toDom('video_fallback_image', {
                    background_type: 'image',
                    video_fallback_image: []
                }) || null)).toBe('');
            });

            it('Should encode and decode a supplied fallback image regardless of background type', function () {
                expect(model.fromDom(model.toDom('video_fallback_image', {
                    background_type: 'image',
                    video_fallback_image: [
                        {
                            url: 'http://example.com/media/fallback.jpg'
                        }
                    ]
                }))[0].url).toBe('http://example.com/media/fallback.jpg');
            });
        });
    });
});
