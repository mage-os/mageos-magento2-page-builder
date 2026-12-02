/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */

import {DataObject} from "../../data-store";
import {get} from "../../utils/object";
import ConverterInterface from "../converter-interface";

/**
 * @api
 */
export default class LazyLoading implements ConverterInterface {
    public fromDom(value: string): string {
        return typeof value === "string" && value.toLowerCase() === "lazy" ? "1" : "0";
    }

    public toDom(name: string, data: DataObject): string | boolean {
        const value = get<string | number | boolean>(data, name);

        return !value || "0" === value ? false : "lazy";
    }
}
