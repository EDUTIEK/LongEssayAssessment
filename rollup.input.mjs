import il from 'ilias';
import TinyHelper from "./src/Js/TinyHelper.js";
import ToolsHandler from "./src/Js/ToolsHandler.js";
import InstanceLock from "./src/Js/InstanceLock.js";

il.Xlas = il.Xlas || {};
il.Xlas.TinyHelper = il.Xlas.TinyHelper || new TinyHelper();
il.Xlas.ToolsHandler = il.Xlas.ToolsHandler || new ToolsHandler();
il.Xlas.InstanceLock = il.Xlas.InstanceLock || new InstanceLock();

