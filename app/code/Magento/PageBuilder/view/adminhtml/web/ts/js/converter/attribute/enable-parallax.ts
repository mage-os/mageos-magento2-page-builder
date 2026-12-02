/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */

import {DataObject} from "../../data-store";
import {get} from "../../utils/object";
import ConverterInterface from "../converter-interface";

export default class EnableParallax implements ConverterInterface {
    public fromDom(value: string): string {
        return value === null || value === undefined ? "0" : value;
    }

    public toDom(name: string, data: DataObject): string | boolean {
        const value = get<string | number>(data, name);

        if (!value || value === "0") {
            return false;
        }

        return value.toString();
    }
}
