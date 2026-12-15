/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */

import {DataObject} from "../../data-store";
import {get} from "../../utils/object";
import ConverterInterface from "../converter-interface";
import Src from "./src";

export default class VideoFallbackSrc implements ConverterInterface {
    private src: Src = new Src();

    public fromDom(value: string): string | object {
        return this.src.fromDom(value);
    }

    public toDom(name: string, data: DataObject): string | boolean {
        const value = get<Array<{url?: string}>>(data, name);
        const hasImage = !!value && value.length > 0 && !!value[0] && value[0].url !== undefined;

        if (!hasImage) {
            return get<string>(data, "background_type") === "video" ? "" : false;
        }

        return this.src.toDom(name, data);
    }
}
