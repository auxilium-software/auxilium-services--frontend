<?php

namespace Auxilium\Enumerators;

enum CaseCapability: string
{
    case VIEW_SUMMARY = "ViewSummary";

    case VIEW_INTERNAL_DETAIL = "ViewInternalDetail";

    case VIEW_PROPERTIES = "ViewProperties";

    case VIEW_FILES = "ViewFiles";
    case UPLOAD_FILES = "UploadFiles";
    case DELETE_FILES = "DeleteFiles";

    case VIEW_MESSAGES = "ViewMessages";
    case POST_MESSAGES = "PostMessages";
    case DELETE_MESSAGES = "DeleteMessages";

    case EDIT_CASE = "EditCase";

    case MANAGE_TODOS = "ManageTodos";
    case MANAGE_TIMELINE = "ManageTimeline";
    case MANAGE_PROPERTIES = "ManageProperties";

    case MANAGE_CLIENTS = "ManageClients";
    case MANAGE_WORKERS = "ManageWorkers";
}
